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

namespace mod_privatevideo;

use mod_privatevideo\local\token;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for the signed stream token.
 *
 * @package    mod_privatevideo
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \mod_privatevideo\local\token
 */
#[CoversClass(token::class)]
final class token_test extends \advanced_testcase {
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
    }

    public function test_valid_token_verifies(): void {
        $t = token::create(7, 42, 1000, 300);
        $this->assertSame(token::VALID, token::verify($t, 7, 42, 1000));
        $this->assertSame(token::VALID, token::verify($t, 7, 42, 1300), 'Valid up to and including expiry second.');
    }

    public function test_expired_token_is_rejected(): void {
        $t = token::create(7, 42, 1000, 300);
        $this->assertSame(token::EXPIRED, token::verify($t, 7, 42, 1301));
    }

    public function test_token_is_bound_to_user_and_cm(): void {
        $t = token::create(7, 42, 1000, 300);
        $this->assertSame(token::WRONGUSER, token::verify($t, 8, 42, 1000));
        $this->assertSame(token::WRONGCM, token::verify($t, 7, 43, 1000));
    }

    public function test_tampered_payload_fails_signature(): void {
        $t = token::create(7, 42, 1000, 300);
        [$payload, $sig] = explode('.', $t);
        $forged = rtrim(strtr(base64_encode(json_encode(['u' => 8, 'c' => 42, 'e' => 99999999, 'n' => 'x'])), '+/', '-_'), '=');
        $this->assertSame(token::BADSIGNATURE, token::verify($forged . '.' . $sig, 8, 42, 1000));
        $this->assertSame(token::BADSIGNATURE, token::verify($payload . '.' . strrev($sig), 7, 42, 1000));
    }

    public function test_rotating_the_key_invalidates_tokens(): void {
        $t = token::create(7, 42, 1000, 300);
        set_config('signingkey', bin2hex(random_bytes(32)), 'mod_privatevideo');
        $this->assertSame(token::BADSIGNATURE, token::verify($t, 7, 42, 1000));
    }

    public function test_malformed_tokens(): void {
        foreach (['', 'abc', 'a.b.c', '.sig', 'payload.'] as $bad) {
            $this->assertSame(token::MALFORMED, token::verify($bad, 7, 42, 1000), "Token '$bad'");
        }
    }

    public function test_tokens_are_unique(): void {
        $this->assertNotSame(token::create(7, 42, 1000, 300), token::create(7, 42, 1000, 300));
    }

    public function test_ttl_is_clamped(): void {
        set_config('tokenttl', 5, 'mod_privatevideo');
        $this->assertSame(token::MIN_TTL, token::get_ttl());
        set_config('tokenttl', 999999, 'mod_privatevideo');
        $this->assertSame(token::MAX_TTL, token::get_ttl());
        set_config('tokenttl', 0, 'mod_privatevideo');
        $this->assertSame(token::DEFAULT_TTL, token::get_ttl());
    }
}
