<?php

declare(strict_types=1);

namespace Oyensce\SiteChecker\Config;

use InvalidArgumentException;
use JsonException;

final class ConfigLoader
{
    /**
     * @return array<string, mixed>
     */
    public function load(string $path): array
    {
        if (!is_readable($path)) {
            throw new InvalidArgumentException(
                "Cannot read config file '{$path}'. Check the path given to --config.",
            );
        }
        $contents = file_get_contents($path);
        if ($contents === false) {
            throw new InvalidArgumentException(
                "Cannot read config file '{$path}'. Check the path given to --config.",
            );
        }
        try {
            $decoded = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException(
                "Config file '{$path}' is not valid JSON: {$exception->getMessage()}. Fix the JSON and run again.",
                0,
                $exception,
            );
        }
        if (!is_array($decoded)) {
            throw new InvalidArgumentException(
                "Config file '{$path}' must contain a JSON object, for example {\"timeout\": 5}.",
            );
        }
        $values = [];
        foreach ($decoded as $key => $value) {
            if (!is_string($key)) {
                throw new InvalidArgumentException("Config file '{$path}' must contain a JSON object.");
            }
            $values[$key] = $value;
        }

        return $values;
    }
}
