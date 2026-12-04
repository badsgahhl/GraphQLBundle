<?php

declare(strict_types=1);

namespace Overblog\GraphQLBundle\Definition\ConfigProcessor;

use function is_array;
use function is_callable;

final class PublicFieldsFilterConfigProcessor implements ConfigProcessorInterface
{
    public static function filter(array $fields): array
    {
        // runs for every field of every loaded type: plain loop, the array is only copied if a field is hidden
        foreach ($fields as $fieldName => $field) {
            if (is_array($field) && isset($field['public']) && is_callable($field['public']) && !$field['public']($fieldName)) {
                unset($fields[$fieldName]);
            }
        }

        return $fields;
    }

    public function process(array $config): array
    {
        if (isset($config['fields']) && is_callable($config['fields'])) {
            $config['fields'] = function () use ($config) {
                $fields = $config['fields']();

                return static::filter($fields);
            };
        }

        return $config;
    }
}
