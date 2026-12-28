<?php

declare(strict_types=1);

namespace OCP;

interface IAppConfig {
    public function getValueArray(string $appId, string $key, array $default = [], bool $lazy = false): array;
    public function getValueString(string $appId, string $key, string $default = '', bool $lazy = false): string;
    public function getValueBool(string $appId, string $key, bool $default = false, bool $lazy = false): bool;
    public function getValueInt(string $appId, string $key, int $default = 0, bool $lazy = false): int;
    public function setValueArray(string $appId, string $key, array $value, bool $lazy = false): void;
    public function setValueString(string $appId, string $key, string $value, bool $lazy = false): void;
    public function setValueBool(string $appId, string $key, bool $value, bool $lazy = false): void;
    public function setValueInt(string $appId, string $key, int $value, bool $lazy = false): void;
}
