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

use stored_file;

/**
 * Sends video bytes to the browser with HTTP Range support.
 *
 * @package    mod_privatevideo
 * @copyright  2026 Martin Kiragu <sirmartins6@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class streamer {
    /** @var int Read chunk size. */
    const CHUNK = 262144;

    /**
     * Stream a file stored in Moodle's file API (moodledata, never a public path).
     *
     * @param stored_file $file
     * @param string|null $rangeheader Raw Range header.
     * @return void
     */
    public static function send_stored_file(stored_file $file, ?string $rangeheader): void {
        $size = (int) $file->get_filesize();
        $range = range_request::parse($rangeheader, $size);
        self::prepare_output();
        self::common_headers($file->get_mimetype() ?: 'video/mp4');

        if ($range === false) {
            http_response_code(416);
            header('Content-Range: bytes */' . $size);
            return;
        }
        [$start, $end] = $range ?? [0, $size - 1];
        if ($range !== null) {
            http_response_code(206);
            header("Content-Range: bytes {$start}-{$end}/{$size}");
        }
        header('Content-Length: ' . ($end - $start + 1));
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'HEAD') {
            return;
        }

        $handle = $file->get_content_file_handle();
        fseek($handle, $start);
        $remaining = $end - $start + 1;
        while ($remaining > 0 && !feof($handle) && !connection_aborted()) {
            $chunk = fread($handle, min(self::CHUNK, $remaining));
            if ($chunk === false || $chunk === '') {
                break;
            }
            echo $chunk;
            flush();
            $remaining -= strlen($chunk);
        }
        fclose($handle);
    }

    /**
     * Proxy a video from private external storage, passing the Range header through.
     *
     * The storage URL is never sent to the browser.
     *
     * @param string $url
     * @param string|null $rangeheader
     * @return void
     */
    public static function send_external(string $url, ?string $rangeheader): void {
        $helper = new \core\files\curl_security_helper();
        if (!preg_match('#^https?://#i', $url) || $helper->url_is_blocked($url)) {
            http_response_code(403);
            return;
        }
        self::prepare_output();
        $headers = [];
        if ($rangeheader !== null && range_request::parse($rangeheader, PHP_INT_MAX) !== null) {
            $headers[] = 'Range: ' . $rangeheader;
        }
        $forward = ['content-type', 'content-length', 'content-range', 'accept-ranges', 'last-modified', 'etag'];
        $sentstatus = false;

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_NOBODY => (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'HEAD'),
            CURLOPT_HEADERFUNCTION => function ($ch, $line) use ($forward, &$sentstatus) {
                if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $m)) {
                    http_response_code((int) $m[1]);
                    $sentstatus = true;
                    if (in_array((int) $m[1], [200, 206], true)) {
                        self::common_headers('video/mp4');
                    }
                } else if (strpos($line, ':') !== false) {
                    [$name, $value] = explode(':', $line, 2);
                    if (in_array(strtolower(trim($name)), $forward, true)) {
                        header(trim($name) . ': ' . trim($value));
                    }
                }
                return strlen($line);
            },
            CURLOPT_WRITEFUNCTION => function ($ch, $data) {
                if (connection_aborted()) {
                    return 0;
                }
                echo $data;
                flush();
                return strlen($data);
            },
        ]);
        $ok = curl_exec($ch);
        if (!$ok && !$sentstatus) {
            debugging('mod_privatevideo: external stream failed: ' . curl_error($ch), DEBUG_DEVELOPER);
            http_response_code(502);
        }
        curl_close($ch);
    }

    /**
     * Headers shared by every successful response.
     *
     * @param string $mimetype
     */
    private static function common_headers(string $mimetype): void {
        header('Content-Type: ' . $mimetype);
        header('Accept-Ranges: bytes');
        header('Content-Disposition: inline');
        header('Cache-Control: private, no-store, max-age=0');
        header('X-Content-Type-Options: nosniff');
        header('Cross-Origin-Resource-Policy: same-origin');
        header('X-Robots-Tag: noindex, nofollow');
    }

    /**
     * Drop output buffers and compression so bytes go straight out.
     */
    private static function prepare_output(): void {
        if (function_exists('apache_setenv')) {
            @apache_setenv('no-gzip', '1');
        }
        @ini_set('zlib.output_compression', 'Off');
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        \core_php_time_limit::raise();
    }
}
