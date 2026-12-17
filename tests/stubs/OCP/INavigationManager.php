<?php

declare(strict_types=1);

namespace OCP;

interface INavigationManager {
    public const TYPE_APPS = 'link';
    public function add(callable $entry): void;
}
