<?php

declare(strict_types=1);

namespace OCP\App;

interface IAppManager
{
    public function isInstalled($appId);
    public function isEnabledForUser(string $appId, ?\OCP\IUser $user = null): bool;
}
