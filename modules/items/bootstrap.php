<?php

declare(strict_types=1);

use ArpPhpTest\Modules\ModuleContext;

return static function (ModuleContext $context): void {
    $context->registerCapability('demo.items', ['target' => 'demo.items']);
};
