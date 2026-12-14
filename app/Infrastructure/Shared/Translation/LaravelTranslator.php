<?php

namespace App\Infrastructure\Shared\Translation;

use App\Domain\Shared\Translation\Contracts\TranslatorInterface;
use Illuminate\Contracts\Translation\Translator as IlluminateTranslator;
use LogicException;

/**
 * Adapter to bridge Domain's TranslatorInterface with Laravel's translator.
 */
class LaravelTranslator implements TranslatorInterface
{
    public function __construct(private readonly IlluminateTranslator $translator) {}

    public function has(string $key, ?string $locale = null): bool
    {
        return $this->translator->has($key, $locale);
    }

    public function translate(string $key): string
    {
        $text = $this->translator->get($key);
        if (!is_string($text)) {
            throw new LogicException('Translation key ' . $key . ' is not a single text');
        }

        return $text;
    }
}
