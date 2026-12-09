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
            return new static($value['key'], (array) ($value['parameters'] ?? []));
        }

        if (\is_string($value)) {
            $trimmed = \trim($value);

            if (\str_starts_with($trimmed, '{') && \str_ends_with($trimmed, '}')) {
                $decoded = \json_decode($trimmed, true);
                if (\is_array($decoded) && isset($decoded['key']) && \is_string($decoded['key'])) {
                    return new static($decoded['key'], (array) ($decoded['parameters'] ?? []));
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
                if (\is_string($paramValue) && \str_starts_with($paramValue, 'art::')) {
                    $params[$paramKey] = __($paramValue, [], $locale);
                } else {
                    $params[$paramKey] = $paramValue;
                }
            }

            return __($parsed->key, $params, $locale);
        }

        if (Lang::has($parsed, $locale)) {
            return __($parsed, [], $locale);
        }

        return $parsed;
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
            'parameters' => $this->parameters,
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
