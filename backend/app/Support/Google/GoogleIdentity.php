<?php

namespace App\Support\Google;

/** The Google account someone just signed in with. */
final readonly class GoogleIdentity
{
    public function __construct(
        /** Google's permanent id for the account ("sub"); never changes, unlike the address. */
        public string $id,
        public string $email,
        /** Google has checked the person controls this address. We only trust verified ones. */
        public bool $emailVerified,
    ) {}
}
