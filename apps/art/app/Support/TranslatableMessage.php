<?php

namespace Metafori\Art\Support;

use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Contracts\Support\Jsonable;
use Illuminate\Support\Facades\Lang;
use JsonSerializable;
use Stringable;

final class TranslatableMessage implements Arrayable, Jsonable, JsonSerializable, Stringable
{
    /**
     * @param  array<string, mixed>  $parameters
     */
    public function __construct(
        public string $key,
        public array $parameters = [],
    ) {}

    /**
     * @param  array<string, mixed>  $parameters
     */
    public static function make(string $key, array $parameters = []): static
    {
        return new self($key, $parameters);
    }

    public static function from(mixed $value): static|string
    {
        if ($value instanceof static) {
            return $value;
        }

        if (\is_array($value) && isset($value['key']) && \is_string($value['key'])) {
            return new static($value['key'], static::hydrateParameters((array) ($value['parameters'] ?? [])));
        }

        if (\is_string($value)) {
            $trimmed = \trim($value);

            if (\str_starts_with($trimmed, '{') && \str_ends_with($trimmed, '}')) {
                $decoded = \json_decode($trimmed, true);
                if (\is_array($decoded) && isset($decoded['key']) && \is_string($decoded['key'])) {
                    return new static($decoded['key'], static::hydrateParameters((array) ($decoded['parameters'] ?? [])));
                }
            }

            if (\str_starts_with($trimmed, 'art::')) {
                return new static($trimmed);
            }

            return $trimmed;
        }

        return (string) $value;
    }

    public static function translate(mixed $value, ?string $locale = null): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        $parsed = static::from($value);

        if ($parsed instanceof static) {
            $params = [];
            foreach ($parsed->parameters as $paramKey => $paramValue) {
                if ($paramValue instanceof static) {
                    $params[$paramKey] = static::translate($paramValue, $locale);
                } else {
                    $params[$paramKey] = $paramValue;
                }
            }

            $translated = __($parsed->key, $params, $locale);

            return \is_string($translated) ? $translated : $parsed->key;
        }

        if (Lang::has($parsed, $locale)) {
            $translated = __($parsed, [], $locale);

            return \is_string($translated) ? $translated : $parsed;
        }

        return $parsed;
    }

    /**
     * @param  array<mixed>  $parameters
     * @return array<string, mixed>
     */
    private static function hydrateParameters(array $parameters): array
    {
        $hydrated = [];

        foreach ($parameters as $paramKey => $paramValue) {
            if (\is_array($paramValue) && isset($paramValue['key']) && \is_string($paramValue['key'])) {
                $hydrated[(string) $paramKey] = static::from($paramValue);
            } else {
                $hydrated[(string) $paramKey] = $paramValue;
            }
        }

        return $hydrated;
    }

    public function trans(?string $locale = null): string
    {
        return static::translate($this, $locale);
    }

    /**
     * @return array{key: string, parameters: array<string, mixed>}
     */
    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'parameters' => \array_map(
                fn (mixed $value): mixed => $value instanceof self ? $value->toArray() : $value,
                $this->parameters,
            ),
        ];
    }

    /**
     * @return array{key: string, parameters: array<string, mixed>}
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    public function toJson($options = 0): string
    {
        return (string) \json_encode($this->jsonSerialize(), $options);
    }

    public function __toString(): string
    {
        return static::translate($this);
    }
}
