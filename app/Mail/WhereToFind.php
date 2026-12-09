<?php

namespace App\Mail;

/**
 * Customer emails carry no links back to the website: in place of a button, they say
 * where to find the page after signing in, using the sidebar names the customer sees.
 * Links to staff pages are not changed (forUrl returns null for them).
 */
final class WhereToFind
{
    /** The "where to find it" line for a customer page, or null when the link is not one. */
    public static function forUrl(?string $url): ?string
    {
        $path = '/'.trim((string) parse_url((string) $url, PHP_URL_PATH), '/');

        return match (true) {
            str_starts_with($path, '/customer/billing') => 'sign in to your account and open Billing & Payments.',
            str_starts_with($path, '/customer/new-request') => 'sign in to your account and open New Service Request.',
            str_starts_with($path, '/customer/projects') => 'sign in to your account and open My Projects, then your project.',
            $path === '/customer' || str_starts_with($path, '/customer/') => 'sign in to your account.',
            default => null,
        };
    }
}
