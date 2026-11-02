<?php

namespace App\Support\Gmail;

use Carbon\CarbonImmutable;

/** What Google's token endpoint answers. */
final readonly class GoogleTokens
{
    /** @param  list<string>  $scopes  the permissions the person actually granted */
    public function __construct(
        public string $accessToken,
        public ?string $refreshToken,
        public CarbonImmutable $expiresAt,
        public array $scopes,
    ) {}

    /**
     * Google's consent screen lets people untick individual permissions.
     * Without this one we can't read mail, so connecting would be pointless.
     */
    public function allowsReadingMail(): bool
    {
        return in_array(Gmail::SCOPE, $this->scopes, true);
    }

    /** @param  array<string, mixed>  $json */
    public static function fromResponse(array $json): self
    {
        return new self(
            accessToken: (string) $json['access_token'],
            refreshToken: isset($json['refresh_token']) ? (string) $json['refresh_token'] : null,
            // Renew a minute early, so a token never expires halfway through a sync.
            expiresAt: CarbonImmutable::now()->addSeconds(max(0, (int) ($json['expires_in'] ?? 3600) - 60)),
            scopes: array_values(array_filter(explode(' ', (string) ($json['scope'] ?? '')))),
        );
    }
}
