<?php

namespace ErnestDefoe\Marginalia\Extend;

use Flarum\Extend\ExtenderInterface;
use Flarum\Extension\Extension;
use Illuminate\Contracts\Container\Container;

/**
 * Let readers highlight, annotate and bookmark your extension's content.
 *
 *     (new \ErnestDefoe\Marginalia\Extend\Source())->add(MySource::class)
 *
 * MySource implements ErnestDefoe\Marginalia\Source\Source. Wrap it in
 * Extend\Conditional ->whenExtensionEnabled('ernestdefoe-marginalia', …) so
 * your extension does not need Marginalia installed. On the frontend, mark the
 * element that holds the text with `data-marginalia-source="<name>"` and
 * `data-marginalia-id="<id>"` (see README).
 */
class Source implements ExtenderInterface
{
    /** @var list<class-string<\ErnestDefoe\Marginalia\Source\Source>> */
    private array $sources = [];

    /**
     * @param class-string<\ErnestDefoe\Marginalia\Source\Source> $source
     */
    public function add(string $source): self
    {
        $this->sources[] = $source;

        return $this;
    }

    public function extend(Container $container, ?Extension $extension = null): void
    {
        $container->tag($this->sources, 'ernestdefoe-marginalia.sources');
    }
}
