<?php

declare(strict_types=1);

namespace OCP;

interface IURLGenerator {
    public function imagePath(string $appName, string $file): string;
    public function linkToRouteAbsolute(string $routeName, array $arguments = []): string;
}
