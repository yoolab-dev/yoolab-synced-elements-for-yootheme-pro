<?php

declare(strict_types=1);

namespace SyncedElements;

use YOOtheme\Translator;

/** Adds our texts to YOOtheme's translator, so the customizer and the builder show them in the administrator's language. */
final class Translations
{
    public function __construct(private readonly Translator $translator) {}

    /** `customizer.init` */
    public function handle(): void
    {
        Guard::run('translations', function (): void {
            $file = Texts::file($this->translator->getLocale());
            if ($file !== null) {
                $this->translator->addResource($file);
            }
        });
    }
}
