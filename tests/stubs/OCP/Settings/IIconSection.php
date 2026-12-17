<?php

declare(strict_types=1);

namespace OCP\Settings;

interface IIconSection {
    public function getID();
    public function getName();
    public function getPriority();
    public function getIcon();
}
