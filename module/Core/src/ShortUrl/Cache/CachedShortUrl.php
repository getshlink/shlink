<?php

declare(strict_types=1);

namespace Shlinkio\Shlink\Core\ShortUrl\Cache;

use Cake\Chronos\Chronos;

use function is_array;
use function is_bool;
use function is_string;

final readonly class CachedShortUrl
{
    public function __construct(
        public string $id,
        public string $longUrl,
        public bool $forwardQuery,
        public string|null $validSince,
        public string|null $validUntil,
    ) {}

    public static function tryFromArray(mixed $data): self|null
    {
        if (
            !is_array($data)
            || !isset($data['id'], $data['longUrl'], $data['forwardQuery'])
            || !is_string($data['id'])
            || !is_string($data['longUrl'])
            || !is_bool($data['forwardQuery'])
        ) {
            return null;
        }

        $validSince = $data['validSince'] ?? null;
        $validUntil = $data['validUntil'] ?? null;
        if (
            (
                $validSince !== null
                && !is_string($validSince)
            )
            || (
                $validUntil !== null
                && !is_string($validUntil)
            )
        ) {
            return null;
        }

        return new self(
            id: $data['id'],
            longUrl: $data['longUrl'],
            forwardQuery: $data['forwardQuery'],
            validSince: $validSince,
            validUntil: $validUntil,
        );
    }

    /**
     * @return array{id: string, longUrl: string, forwardQuery: bool, validSince: string|null, validUntil: string|null}
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'longUrl' => $this->longUrl,
            'forwardQuery' => $this->forwardQuery,
            'validSince' => $this->validSince,
            'validUntil' => $this->validUntil,
        ];
    }

    public function isEnabled(): bool
    {
        $now = Chronos::now();
        if ($this->validSince !== null && Chronos::parse($this->validSince)->greaterThan($now)) {
            return false;
        }
        if ($this->validUntil !== null && Chronos::parse($this->validUntil)->lessThan($now)) {
            return false;
        }

        return true;
    }
}
