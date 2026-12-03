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
        'an owner disabling LeanLib in standalone goes to My Apps' => ['owner', true, 'LeanLib', 'disable', 'plugins/myapps'],
        'an admin removing LeanLib in Company Settings goes to My Apps' => ['admin', false, 'LeanLib', 'remove', 'plugins/myapps'],
        'a delegated manager without the host role goes to the dashboard' => ['readonly', true, 'LeanLib', 'remove', 'dashboard/home'],
        'a failed self action stays in standalone' => ['owner', true, 'LeanLib', null, 'LeanLib/integrations?libraryPlugin=LeanLib'],
        'a failed self action stays in Company Settings' => ['owner', false, 'LeanLib', null, 'setting/editCompanySettings?libraryPlugin=LeanLib#integrations'],
        'enabling LeanLib keeps the selection' => ['owner', true, 'LeanLib', 'enable', 'LeanLib/integrations?libraryPlugin=LeanLib'],
        'disabling another plugin keeps the selection' => ['owner', true, 'SmokeAbsent', 'disable', 'LeanLib/integrations?libraryPlugin=SmokeAbsent'],
        'removing a legacy registration does not retire LeanLib' => ['owner', false, 'LeantimeLib', 'remove', 'setting/editCompanySettings?libraryPlugin=LeantimeLib#integrations'],
    ];

    foreach ($cases as $description => [$role, $standalone, $folder, $successfulAction, $expected]) {
        Auth::$role = $role;
        $actual = PluginManagerLocation::afterAction($standalone, $folder, $successfulAction);
        if ($actual !== BASE_URL.$expected) {
            throw new RuntimeException($description.'. Got '.$actual);
        }
    }

    echo "Plugin self-management return checks passed.\n";
}
