<?php

namespace App\Support\Session;

use Illuminate\Session\DatabaseSessionHandler;

/**
 * Records which tenant user (user_id, guard "web") and which platform admin
 * (platform_admin_id, guard "platform") own a session, so device lists and
 * revocation never confuse the two identity tables.
 */
class HrmsDatabaseSessionHandler extends DatabaseSessionHandler
{
    protected function addUserInformation(&$payload)
    {
        if ($this->container && $this->container->bound('auth')) {
            $auth = $this->container->make('auth');
            $payload['user_id'] = $auth->guard('web')->id();
            $payload['platform_admin_id'] = $auth->guard('platform')->id();
        }

        return $this;
    }
}
