<?php

namespace App\Concerns;

/**
 * Resolves an i18n JSON attribute (e.g. `name`, `description`) to a single
 * locale with graceful fallback: requested locale → the restaurant's default
 * locale → the first available translation. A missing `hi` never renders blank.
 */
trait HasI18nContent
{
    public function translate(string $attribute, ?string $locale = null): ?string
    {
        $values = $this->getAttribute($attribute);

        if (! is_array($values)) {
            return $values;
        }

        $locale ??= app()->getLocale();
        $fallback = $this->restaurant?->default_locale ?? config('app.locale', 'en');

        if (isset($values[$locale]) && $values[$locale] !== '') {
            return $values[$locale];
        }

        if (isset($values[$fallback]) && $values[$fallback] !== '') {
            return $values[$fallback];
        }

        $first = reset($values);

        return $first === false ? null : $first;
    }
}
