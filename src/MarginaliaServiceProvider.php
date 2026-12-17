<?php

namespace ErnestDefoe\Marginalia;

use ErnestDefoe\Marginalia\Source\Sources;
use Flarum\Foundation\AbstractServiceProvider;

class MarginaliaServiceProvider extends AbstractServiceProvider
{
    public function register(): void
    {
        $this->container->singleton(Sources::class, fn ($container) => new Sources($container->tagged('ernestdefoe-marginalia.sources')));
    }
}
