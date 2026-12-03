<?php

namespace Leantime\Domain\Auth\Models {
    final class Roles
    {
        public static string $owner = 'owner';
        public static string $admin = 'admin';
    }
}

namespace Leantime\Domain\Auth\Services {
    final class Auth
    {
        public static string $role;

        public static function userHasRole(array $roles, bool $global): bool
        {
            if (! $global) {
                throw new \RuntimeException('My Apps requires a global role check.');
            }

            return in_array(self::$role, $roles, true);
        }
    }
}

namespace {
    use Leantime\Domain\Auth\Services\Auth;
    use Leantime\Plugins\LeanLib\Services\PluginManagerLocation;

    require_once __DIR__.'/../Services/PluginManagerLocation.php';

    define('BASE_URL', 'https://leantime.example.test/workspace/');

    $cases = [
        'an owner disabling LeanLib goes to My Apps' => ['owner', 'LeanLib', 'disable', BASE_URL.'plugins/myapps'],
        'an admin removing LeanLib goes to My Apps' => ['admin', 'LeanLib', 'remove', BASE_URL.'plugins/myapps'],
        'a delegated manager without the host role goes to the dashboard' => ['readonly', 'LeanLib', 'remove', BASE_URL.'dashboard/home'],
        'a failed self action retains the manager return' => ['owner', 'LeanLib', null, null],
        'enabling LeanLib retains the manager return' => ['owner', 'LeanLib', 'enable', null],
        'disabling another plugin retains the manager return' => ['owner', 'SmokeAbsent', 'disable', null],
        'removing a legacy registration does not retire LeanLib' => ['owner', 'LeantimeLib', 'remove', null],
    ];

    foreach ($cases as $description => [$role, $folder, $successfulAction, $expected]) {
        Auth::$role = $role;
        $actual = PluginManagerLocation::nativeAfterSelfAction($folder, $successfulAction);
        if ($actual !== $expected) {
            throw new RuntimeException($description.'. Got '.$actual);
        }
    }

    echo "Plugin self-management return checks passed.\n";
}
