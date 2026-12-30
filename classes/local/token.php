<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace mod_privatevideo\local;

/**
 * Short-lived HMAC stream token bound to one user and one course module.
 *
 * Format: base64url(json payload) "." base64url(hmac_sha256(payload, sitekey)).
 * The payload carries the user id, course module id, expiry and a random nonce.
 *
 * @package    mod_privatevideo
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class token {
    /** @var int Default lifetime in seconds when the admin setting is missing. */
    const DEFAULT_TTL = 900;

    /** @var int Lower bound for the lifetime setting. */
    const MIN_TTL = 30;

    /** @var int Upper bound for the lifetime setting (4 hours). */
    const MAX_TTL = 14400;

    /** Verification result: token is valid. */
    const VALID = 'valid';
    /** Verification result: token is malformed. */
    const MALFORMED = 'malformed';
    /** Verification result: signature does not match. */
    const BADSIGNATURE = 'badsignature';
    /** Verification result: token has expired. */
    const EXPIRED = 'expired';
    /** Verification result: token was issued to another user. */
    const WRONGUSER = 'wronguser';
    /** Verification result: token was issued for another activity. */
    const WRONGCM = 'wrongcm';

    /**
     * Return the site signing key, creating it on first use.
     *
     * @return string Raw key bytes.
     */
    public static function get_signing_key(): string {
        $key = get_config('mod_privatevideo', 'signingkey');
        if (empty($key)) {
            $key = bin2hex(random_bytes(32));
            set_config('signingkey', $key, 'mod_privatevideo');
        }
        return hex2bin($key);
    }

    /**
     * Configured lifetime, clamped to a safe range.
     *
     * @return int Seconds.
     */
    public static function get_ttl(): int {
        $ttl = (int) get_config('mod_privatevideo', 'tokenttl');
        if ($ttl <= 0) {
            $ttl = self::DEFAULT_TTL;
        }
        return max(self::MIN_TTL, min(self::MAX_TTL, $ttl));
    }

    /**
     * Create a signed token.
     *
     * @param int $userid User the token is issued to.
     * @param int $cmid Course module the token unlocks.
     * @param int|null $now Current time (injectable for tests).
     * @param int|null $ttl Lifetime override in seconds.
     * @return string
     */
    public static function create(int $userid, int $cmid, ?int $now = null, ?int $ttl = null): string {
        $now = $now ?? time();
        $ttl = $ttl ?? self::get_ttl();
        $payload = json_encode([
            'u' => $userid,
            'c' => $cmid,
            'e' => $now + $ttl,
            'n' => bin2hex(random_bytes(8)),
        ]);
        $encoded = self::b64url_encode($payload);
        return $encoded . '.' . self::sign($encoded);
    }

    /**
     * Verify a token for the given user and course module.
     *
     * @param string $token Token as received.
     * @param int $userid Current user.
     * @param int $cmid Requested course module.
     * @param int|null $now Current time (injectable for tests).
     * @return string One of the class result constants; self::VALID on success.
     */
    public static function verify(string $token, int $userid, int $cmid, ?int $now = null): string {
        $now = $now ?? time();
        $parts = explode('.', $token);
        if (count($parts) !== 2 || $parts[0] === '' || $parts[1] === '') {
            return self::MALFORMED;
        }
        [$encoded, $signature] = $parts;
        if (!hash_equals(self::sign($encoded), $signature)) {
            return self::BADSIGNATURE;
        }
        $payload = json_decode(self::b64url_decode($encoded), true);
        if (!is_array($payload) || !isset($payload['u'], $payload['c'], $payload['e'])) {
            return self::MALFORMED;
        }
        if ((int) $payload['e'] < $now) {
            return self::EXPIRED;
        }
        if ((int) $payload['u'] !== $userid) {
            return self::WRONGUSER;
        }
        if ((int) $payload['c'] !== $cmid) {
            return self::WRONGCM;
        }
        return self::VALID;
    }

    /**
     * HMAC-SHA256 signature of the encoded payload, base64url encoded.
     *
     * @param string $encoded
     * @return string
     */
    private static function sign(string $encoded): string {
        return self::b64url_encode(hash_hmac('sha256', $encoded, self::get_signing_key(), true));
    }

    /**
     * URL-safe base64 without padding.
     *
     * @param string $data
     * @return string
     */
    private static function b64url_encode(string $data): string {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    /**
     * Decode URL-safe base64.
     *
     * @param string $data
     * @return string
     */
    private static function b64url_decode(string $data): string {
        return (string) base64_decode(strtr($data, '-_', '+/'), true);
    }
}
