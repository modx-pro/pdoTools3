<?php

declare(strict_types=1);

namespace ModxPro\PdoTools\Tests\Integration;

use MODX\Revolution\modUser;
use MODX\Revolution\modUserGroup;
use MODX\Revolution\modUserGroupMember;
use MODX\Revolution\modUserProfile;

class SnippetPdoUsersTest extends ModxTestCase
{
    /** @var array<int, array{0: string, 1: int}> [class, id] rows to delete in tearDown */
    private $cleanup = [];

    protected function tearDown(): void
    {
        foreach (array_reverse($this->cleanup) as [$class, $id]) {
            if ($obj = self::$modx->getObject($class, $id)) {
                $obj->remove();
            }
        }
        $this->cleanup = [];
        parent::tearDown();
    }

    private function ensureUser(string $username): int
    {
        $user = self::$modx->getObject(modUser::class, ['username' => $username]);
        if (!$user) {
            $user = self::$modx->newObject(modUser::class);
            $user->set('username', $username);
            $user->set('password', 'pdousers-test-password');
            $user->set('active', 1);
            $user->save();
            $this->cleanup[] = [modUser::class, (int)$user->get('id')];
        }
        $userId = (int)$user->get('id');
        $profile = self::$modx->getObject(modUserProfile::class, ['internalKey' => $userId]);
        if (!$profile) {
            $profile = self::$modx->newObject(modUserProfile::class);
            $profile->set('internalKey', $userId);
            $profile->set('blocked', 0);
            $profile->save();
            $this->cleanup[] = [modUserProfile::class, (int)$profile->get('id')];
        }

        return $userId;
    }

    private function ensureGroup(string $name): int
    {
        $group = self::$modx->getObject(modUserGroup::class, ['name' => $name]);
        if (!$group) {
            $group = self::$modx->newObject(modUserGroup::class);
            $group->set('name', $name);
            $group->set('parent', 0);
            $group->set('rank', 0);
            $group->save();
            $this->cleanup[] = [modUserGroup::class, (int)$group->get('id')];
        }

        return (int)$group->get('id');
    }

    private function addMember(int $userId, int $groupId): void
    {
        $member = self::$modx->getObject(modUserGroupMember::class, [
            'member' => $userId,
            'user_group' => $groupId,
        ]);
        if (!$member) {
            $member = self::$modx->newObject(modUserGroupMember::class);
            $member->set('member', $userId);
            $member->set('user_group', $groupId);
            $member->set('role', 1);
            $member->save();
            $this->cleanup[] = [modUserGroupMember::class, (int)$member->get('id')];
        }
    }

    /**
     * @return array<int, string>
     */
    private function usernamesFrom(array $props): array
    {
        $rows = $this->runPdoSnippet('pdoUsers', array_merge([
            'return' => 'data',
            'limit' => 0,
        ], $props));

        return array_map(
            static fn($row) => (string)($row['username'] ?? ''),
            is_array($rows) ? $rows : []
        );
    }

    public function testExcludedGroupRemovesMultiGroupUser(): void
    {
        // #61: a user in two groups must disappear entirely when one
        // group is excluded — by id and by name alike.
        $groupX = $this->ensureGroup('PD61GroupX');
        $groupY = $this->ensureGroup('PD61GroupY');
        $twoGroupsUser = $this->ensureUser('pdousers61two');
        $oneGroupUser = $this->ensureUser('pdousers61one');
        $this->addMember($twoGroupsUser, $groupX);
        $this->addMember($twoGroupsUser, $groupY);
        $this->addMember($oneGroupUser, $groupY);

        $byId = $this->usernamesFrom(['groups' => '-' . $groupX]);
        $this->assertNotContains('pdousers61two', $byId);
        $this->assertContains('pdousers61one', $byId);

        $byName = $this->usernamesFrom(['groups' => '-PD61GroupX']);
        $this->assertNotContains('pdousers61two', $byName);
        $this->assertContains('pdousers61one', $byName);
    }

    public function testUnresolvedNamesEmptyResultAndCaseInsensitiveMatch(): void
    {
        // #62: a positive name that resolves to nothing must yield an
        // empty result instead of silently dropping the filter; name
        // matching is case-insensitive on ci collations.
        $this->ensureUser('pdousers62main');

        $this->assertSame([], $this->usernamesFrom(['users' => 'pdousers62ghost']));

        $upper = $this->usernamesFrom(['users' => 'PDOUSERS62MAIN']);
        $this->assertContains('pdousers62main', $upper);

        $mixed = $this->usernamesFrom(['users' => 'pdousers62main,pdousers62ghost']);
        $this->assertContains('pdousers62main', $mixed);

        // Non-ASCII case folding (mb_strtolower): a Cyrillic username
        // in another case still resolves on ci collations.
        $this->ensureUser('пдоюз62главный');
        $cyrillic = $this->usernamesFrom(['users' => 'ПДОЮЗ62ГЛАВНЫЙ']);
        $this->assertContains('пдоюз62главный', $cyrillic);
    }

    public function testStringSelectAndResourceParamGate(): void
    {
        // #64: a plain comma-separated &select string must narrow the
        // user class fields; sensitive fields stay rejected under the
        // default pdotools_remove_user_sensitive_data; &useWeblinkUrl
        // must not fabricate a resource URL from the user id.
        $this->ensureUser('pdousers64main');

        $rows = $this->runPdoSnippet('pdoUsers', [
            'users' => 'pdousers64main',
            'return' => 'data',
            'select' => 'id,username',
        ]);
        $this->assertIsArray($rows);
        $this->assertNotEmpty($rows);
        $this->assertArrayHasKey('username', $rows[0]);
        $this->assertArrayNotHasKey('primary_group', $rows[0]);

        // Pin the documented default so the empty result below does
        // not depend on a customized stand DB (cf. FetchGetCollectionTest).
        self::$modx->setOption('pdotools_remove_user_sensitive_data', true);
        $sensitive = $this->runPdoSnippet('pdoUsers', [
            'users' => 'pdousers64main',
            'return' => 'data',
            'select' => 'password,username',
        ]);
        $this->assertEmpty($sensitive);

        $chunked = $this->runPdoSnippet('pdoUsers', [
            'users' => 'pdousers64main',
            'useWeblinkUrl' => 1,
            'tpl' => '@INLINE L:[[+link]]:E',
        ]);
        $this->assertSame('L::E', trim((string)$chunked));
    }

    public function testListsAdminUser(): void
    {
        $out = $this->runPdoSnippet('pdoUsers', [
            'limit' => 5,
            'return' => 'ids',
        ]);

        $this->assertIsString($out);
    }

    public function testInvalidClassFallsBackToModUser(): void
    {
        // #47: a non-existent / non-modUser class must fall back to
        // modUser instead of breaking the selection.
        $out = $this->runPdoSnippet('pdoUsers', [
            'limit' => 5,
            'return' => 'ids',
            'class' => 'NoSuchUserClass47',
        ]);

        $this->assertIsString($out);
        $this->assertNotSame('', $out);
    }

    public function testShortAndLowercaseClassNamesResolve(): void
    {
        // #47: short names and wrong case canonicalize to modUser.
        $out = $this->runPdoSnippet('pdoUsers', [
            'limit' => 5,
            'return' => 'ids',
            'class' => 'moduser',
        ]);

        $this->assertIsString($out);
        $this->assertNotSame('', $out);
    }

    public function testToPlaceholderHonoredInDataMode(): void
    {
        // #65: &return=data must set &toPlaceholder (and separate
        // placeholders) before returning the array for programmatic
        // callers, like pdoNeighbors/pdoCrumbs already do.
        $this->ensureUser('pdousers65main');

        $previous = self::$modx->getPlaceholder('usersData65');
        $previousSeparate = self::$modx->getPlaceholder('sep650username');
        try {
            $out = $this->runPdoSnippet('pdoUsers', [
                'return' => 'data',
                'toPlaceholder' => 'usersData65',
                'users' => 'pdousers65main',
            ]);
            $this->assertIsArray($out);
            $stored = self::$modx->getPlaceholder('usersData65');
            $this->assertIsArray($stored);
            $this->assertSame(['pdousers65main'], array_column($stored, 'username'));

            // Both placeholder parameters in a single data call: the
            // separate placeholders are flattened by setPlaceholders
            // into <prefix><index><field> keys (sep650username).
            $out = $this->runPdoSnippet('pdoUsers', [
                'return' => 'data',
                'toPlaceholder' => 'usersData65',
                'toSeparatePlaceholders' => 'sep65',
                'users' => 'pdousers65main',
            ]);
            $this->assertIsArray($out);
            $this->assertSame('pdousers65main', self::$modx->getPlaceholder('sep650username'));
            $stored = self::$modx->getPlaceholder('usersData65');
            $this->assertIsArray($stored);
            $this->assertSame(['pdousers65main'], array_column($stored, 'username'));

            // Empty result in data mode still sets the placeholder.
            $out = $this->runPdoSnippet('pdoUsers', [
                'return' => 'data',
                'toPlaceholder' => 'usersData65',
                'users' => 'pdousers65nonexist',
            ]);
            $this->assertSame([], $out);
            $this->assertSame([], self::$modx->getPlaceholder('usersData65'));

            // Direct return still works without toPlaceholder.
            $out = $this->runPdoSnippet('pdoUsers', [
                'return' => 'data',
                'limit' => 5,
            ]);
            $this->assertIsArray($out);
        } finally {
            self::$modx->setPlaceholder('usersData65', $previous);
            self::$modx->setPlaceholder('sep650username', $previousSeparate);
        }
    }
}
