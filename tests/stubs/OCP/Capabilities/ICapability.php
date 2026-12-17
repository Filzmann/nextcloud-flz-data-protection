<?php

declare(strict_types=1);

namespace OCP\Capabilities;

interface ICapability {
    /** @return array<string, mixed> */
    public function getCapabilities(): array;
}
