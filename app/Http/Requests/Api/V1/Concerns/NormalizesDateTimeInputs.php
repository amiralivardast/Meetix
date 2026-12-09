<?php

namespace App\Http\Requests\Api\V1\Concerns;

use App\Support\Iso8601DateTime;

trait NormalizesDateTimeInputs
{
    protected function normalizeDateTimeFields(array $fields): void
    {
        $normalized = [];

        foreach ($fields as $field) {
            if (! $this->exists($field)) {
                continue;
            }

            $normalized[$field] = Iso8601DateTime::normalizeForTimezone(
                $this->input($field),
                config('app.timezone')
            );
        }

        $this->merge($normalized);
    }

    protected function normalizeNestedDateTimeFields(string $parent, array $fields): void
    {
        $items = $this->input($parent);

        if (! is_array($items)) {
            return;
        }

        foreach ($items as $index => $item) {
            if (! is_array($item)) {
                continue;
            }

            foreach ($fields as $field) {
                if (array_key_exists($field, $item)) {
                    $items[$index][$field] = Iso8601DateTime::normalizeForTimezone(
                        $item[$field],
                        config('app.timezone')
                    );
                }
            }
        }

        $this->merge([$parent => $items]);
    }
}
