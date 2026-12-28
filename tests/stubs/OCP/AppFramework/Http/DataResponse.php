<?php

declare(strict_types=1);

namespace OCP\AppFramework\Http;

class DataResponse {
    public function __construct(private mixed $data = [], private int $status = 200) {
    }
    public function getData(): mixed { return $this->data; }
    public function getStatus(): int { return $this->status; }
}
