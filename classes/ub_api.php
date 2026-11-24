<?php
// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Client for the Biblioclub API.
 *
 * @package mod_biblioclubrubook
 * @copyright 2022 Pavel Lobanov
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
namespace mod_biblioclubrubook;

/**
 * Biblioclub authentication, search and book access client.
 */
class ub_api {
    /** @var string Base URL of the external service. */
    public const BASE_URL = 'https://biblioclub.ru';

    /**
     * @var string
     */
    public static $authurl = self::BASE_URL . '/index.php';

    /**
     * @var string
     */
    private static $searchurl = self::BASE_URL . '/services/service.php?page=all_search&m=GetBooks&pjson&out=json';

    /**
     * @var string
     */
    private static $booksinfo = self::BASE_URL . '/services/service.php?page=books&m=GetShortInfo_S&pjson&out=json';

    /**
     * @var string
     */
    private static $bookfields = self::BASE_URL . '/services/service.php?page=books&m=GetFields_S&pjson&out=json';

    /**
     * @var string
     */
    private static $bibliodescs = self::BASE_URL . '/services/service.php?page=books&m=GetLibDescs&pjson&out=json';

    /**
     * @var string
     */
    private static $me = self::BASE_URL . '/services/users.php?users_action=check_auth';

    /**
     * @var string
     */
    private static $viewlinks = self::BASE_URL . '/services/service.php?page=sandbox&m=FormOutCodes&pjson&out=json';

    /**
     * @var string
     */
    private static $checkbookaccess = self::BASE_URL . '/services/service.php?page=users&m=CheckUserAccess&pjson&out=json';

    /**
     * @var string
     */
    private static $coverurl = 'https://img.biblioclub.ru/sm_cover/';

    /**
     * @var int
     */
    private static $requesttimeout = 20;

    /** @var int Maximum time in seconds to establish the upstream connection. */
    private static $connecttimeout = 5;

    /**
     * @var int
     */
    private static $onpage = 30;

    /** @var array Default search filters sent to Biblioclub. */
    private static $searchparams = [
        'f_page_view' => 1,
        'formats' => 'pdf',
    ];

    /**
     * Build the organisation-login parameters.
     *
     * @return array Login parameters signed for the current Moodle user.
     */
    public static function build_auth_params() {
        global $USER;
        $domain = get_config('block_biblioclub_ru', 'domain');
        $secretkey = get_config('block_biblioclub_ru', 'secretkey');
        $timestamp = time();
        $userid = $USER->id;
        $login = $USER->username;
        $sign = \block_biblioclub_ru\organisation_login::sign($userid, $secretkey, $timestamp);
        if (strlen($login) < 6) {
            $subid = $userid + 10000;
            $login .= '_' . $subid;
        }
        $params = [
            'page' => 'main',
            'action' => 'auth_for_org',
            'domain' => $domain,
            'user_id' => $userid,
            'login' => $login,
            'time' => $timestamp,
            'sign' => $sign,
            'type' => 6, // FIXME: Confirm the external account role.
            'first_name' => $USER->firstname,
            'last_name' => $USER->lastname,
            'utf' => 1,
        ];
        if ($USER->middlename) {
            $params['parent_name'] = $USER->middlename;
        }

        return $params;
    }

    /**
     * Get the authentication cookie for API requests.
     * @return string|null
     * @throws \dml_exception
     */
    public static function get_auth_cookie() {
        global $SESSION;
        $now = new \DateTime("now", new \DateTimeZone('Europe/Moscow'));
        // Check the cached authentication session.
        if (isset($SESSION->mod_biblioclubrubook_auth) && !empty($SESSION->mod_biblioclubrubook_auth)) {
            // Check that an expiry time is present.
            if (
                isset($SESSION->mod_biblioclubrubook_auth['expires']) &&
                !empty($SESSION->mod_biblioclubrubook_auth['expires'])
            ) {
                // Check the session expiry time.
                if ($SESSION->mod_biblioclubrubook_auth['expires'] > $now->format('Y-m-d H:i:s')) {
                    // Require the cookie and fingerprint-session parameters.
                    if (
                        isset($SESSION->mod_biblioclubrubook_auth['cookie']) &&
                        !empty($SESSION->mod_biblioclubrubook_auth['cookie']) &&
                        !empty($SESSION->mod_biblioclubrubook_auth['fingerprint']) &&
                        !empty($SESSION->mod_biblioclubrubook_auth['useragent'])
                    ) {
                        // Reuse the cached authentication cookie.
                        return $SESSION->mod_biblioclubrubook_auth['cookie'];
                    }
                }
            }
        }
        // Authenticate with the library and capture its cookie.
        $url = static::$authurl . '?' . http_build_query(static::build_auth_params(), '', '&');
        $fingerprint = bin2hex(random_bytes(32));
        $useragent = 'Moodle Biblioclub plugin';
        $curl = static::create_http_client();
        $curl->setHeader(['X-Sign: ' . $fingerprint]);
        $result = $curl->get($url, [], [
            'CURLOPT_SSL_VERIFYHOST' => 2,
            'CURLOPT_SSL_VERIFYPEER' => true,
            'CURLOPT_HEADER' => true,
            'CURLOPT_FOLLOWLOCATION' => false,
            'CURLOPT_TIMEOUT' => static::$requesttimeout,
            'CURLOPT_CONNECTTIMEOUT' => static::$connecttimeout,
            'CURLOPT_USERAGENT' => $useragent,
        ]);
        if ($curl->get_errno()) {
            return null;
        }

        preg_match_all('/^Set-Cookie:[ \t]*([^=;\s]+)=([^;\r\n]*)/mi', (string)$result, $matches, PREG_SET_ORDER);
        $cookies = [];
        foreach ($matches as $match) {
            if (in_array($match[1], ['uinfo', 'u_tm'], true) && $match[2] !== '') {
                $cookies[$match[1]] = $match[2];
            }
        }

        if (!empty($cookies['uinfo'])) {
            $authcookie = implode('; ', array_map(function ($name, $value) {
                return $name . '=' . $value;
            }, array_keys($cookies), $cookies));
            $expires = new \DateTime("now", new \DateTimeZone('Europe/Moscow'));
            $expires->modify("+6 hours");
            $SESSION->mod_biblioclubrubook_auth = [
                'expires' => $expires->format('Y-m-d H:i:s'),
                'cookie' => $authcookie,
                'fingerprint' => $fingerprint,
                'useragent' => $useragent,
            ];
            return $authcookie;
        }
        return null;
    }

    /**
     * Send an authenticated API request through Moodle curl.
     *
     * @param string $url API endpoint.
     * @param string $cookie Authentication cookie header.
     * @param array|null $jsonquery Optional JSON form payload.
     * @return array Decoded response or an empty array on failure.
     */
    public static function curl_request(string $url, string $cookie, $jsonquery = null) {
        global $SESSION;
        $fingerprint = $SESSION->mod_biblioclubrubook_auth['fingerprint'] ?? '';
        $useragent = $SESSION->mod_biblioclubrubook_auth['useragent'] ?? 'Moodle Biblioclub plugin';
        $curl = static::create_http_client();
        $curl->setHeader([
            'Content-Type: application/x-www-form-urlencoded',
            'Cookie: ' . $cookie,
            'X-Sign: ' . $fingerprint,
        ]);
        $options = [
            'CURLOPT_SSL_VERIFYHOST' => 2,
            'CURLOPT_SSL_VERIFYPEER' => true,
            'CURLOPT_MAXREDIRS' => 10,
            'CURLOPT_TIMEOUT' => static::$requesttimeout,
            'CURLOPT_CONNECTTIMEOUT' => static::$connecttimeout,
            'CURLOPT_FOLLOWLOCATION' => true,
            'CURLOPT_USERAGENT' => $useragent,
        ];
        if (empty($jsonquery)) {
            $response = $curl->get($url, [], $options);
        } else {
            $postdata = http_build_query(['p' => json_encode($jsonquery)], '', '&');
            $response = $curl->post($url, $postdata, $options);
        }
        if ($curl->get_errno()) {
            return [];
        }
        if (empty($response)) {
            return [];
        }
        if (is_numeric($response)) {
            return ['data' => $response];
        }
        if (trim($response) === 'false') {
            return ['data' => trim($response)];
        }
        $decoded = json_decode($response, true);
        return is_array($decoded) ? $decoded : [];
    }

    /**
     * Use Moodle's HTTP client so proxy settings and URL security rules apply.
     *
     * @return \curl
     */
    protected static function create_http_client() {
        global $CFG;
        require_once($CFG->libdir . '/filelib.php');
        return new \curl();
    }

    /**
     * Load publication metadata and bibliography for the requested IDs.
     *
     * @param array $bookswithids Publication IDs.
     * @param string $cookie Authentication cookie header.
     * @return array Publication metadata.
     */
    public static function load_books_info(array $bookswithids, $cookie): array {
        $ids = array_map('intval', $bookswithids);
        $booksinfo = static::curl_request(static::$booksinfo, $cookie, [
            'ids' => $ids,
            'sort' => 1,
        ]);

        // Load bibliographic descriptions.

        $libdescs = static::curl_request(static::$bibliodescs, $cookie, $ids);

        foreach ($booksinfo as $i => $bookinfo) {
            foreach ($ids as $id) {
                if (intval($id) === intval($bookinfo['id'])) {
                    $booksinfo[$i]['cname'] = $booksinfo[$i]['name'];
                    $booksinfo[$i]['cover'] = static::$coverurl . $bookinfo['pic'];
                    $booksinfo[$i]['biblio_record'] = $libdescs[$id];
                    $booksinfo[$i]['biblio'] = $libdescs[$id];
                }
            }
        }

        return $booksinfo;
    }

    /**
     * Return the publications available to the external user.
     *
     * @param array $booksid Publication IDs.
     * @param string $cookie Authentication cookie header.
     * @return array Access results keyed by publication ID.
     */
    public static function detect_access(array $booksid, string $cookie): array {
        if (empty($booksid)) {
            return [];
        }
        if (empty($cookie)) {
            return [];
        }

        $uid = static::get_user_id($cookie);

        $jsonquery = [
            "uid" => $uid,
            "ids" => $booksid,
            "tp" => "books",
        ];

        $res = static::curl_request(static::$checkbookaccess, $cookie, $jsonquery);
        if (!isset($res[$booksid[0]])) {
            return [];
        }

        return array_filter($res, function ($value) {
            return intval($value) === 1;
        });
    }

    /**
     * Search publications and paginate the accessible results.
     *
     * @param string $cookie Authentication cookie header.
     * @param string $query Publication title or ID.
     * @param int $page Result page; zero selects the first page.
     * @return array Publications and pagination metadata.
     */
    public static function search_request(string $cookie, string $query, int $page = 0): array {
        if ($page <= 0) {
            $page = 1;
        }

        $meta = [
            'currentPage' => $page,
            'pageCount' => 0,
        ];

        $jsonquery = static::$searchparams;
        $result = ['publications' => [], '_meta' => $meta];

        if (empty($cookie) || empty($query)) {
            return $result;
        }

        if (is_numeric($query)) {
            // Search by publication ID.
            // FIXME: Verify upstream search by publication ID.
            $jsonquery['book_id'] = intval($query);
        } else {
            // Search by publication title.
            $jsonquery['query'] = $query;
        }
        $res = static::curl_request(static::$searchurl, $cookie, $jsonquery);

        if (
            empty($res)
            || !isset($res['info'])
            || !isset($res['info']['total_found'])
            || $res['info']['total_found'] === 0
            || !isset($res['ids'])
            || count($res['ids']) === 0
        ) {
            return $result;
        }

        $accessible = static::detect_access($res['ids'], $cookie);

        $res['ids'] = array_keys($accessible);
        $total = count($res['ids']);

        $totalpages = ceil($total / static::$onpage);

        $result['_meta']['pageCount'] = ($totalpages > 1) ? $totalpages : 1;
        $result['publications'] = static::load_books_info(
            array_slice(
                $res['ids'],
                ($page - 1) * static::$onpage,
                static::$onpage
            ),
            $cookie
        );
        return $result;
    }

    /**
     * Load selected publication fields.
     *
     * @param string $cookie Authentication cookie header.
     * @param int $bookid Publication ID.
     * @param array $fields Fields requested from the API.
     * @return array|null Publication fields or null on failure.
     */
    public static function get_book_fields(string $cookie, int $bookid, array $fields) {
        if (empty($cookie) || empty($bookid) || empty($fields)) {
            return null;
        }
        $bookinfo = static::curl_request(static::$bookfields, $cookie, [
            'cmplx_name' => 1,
            'id' => $bookid,
            'fields' => $fields,
        ]);

        if (empty($bookinfo) || (isset($bookinfo['data']) && $bookinfo['data'] === 'false')) {
            return null;
        }

        return $bookinfo;
    }

    /**
     * Get and cache the external user ID in the Moodle session.
     *
     * @param string $cookie Authentication cookie header.
     * @return int|string|null External user ID or null on failure.
     */
    public static function get_user_id(string $cookie) {
        global $SESSION;
        if (empty($cookie)) {
            return null;
        }
        if (
            isset($SESSION->mod_biblioclubrubook_auth['b_uid']) &&
            !empty($SESSION->mod_biblioclubrubook_auth['b_uid']) &&
            $SESSION->mod_biblioclubrubook_auth['b_uid'] > 0
        ) {
            return $SESSION->mod_biblioclubrubook_auth['b_uid'];
        }

        $res = static::curl_request(self::$me, $cookie);
        if (empty($res) || empty($res['data'])) {
            return null;
        }
        $SESSION->mod_biblioclubrubook_auth['b_uid'] = $res['data'];
        return $res['data'];
    }


    /**
     * Get a validated reader URL for the requested book pages.
     *
     * @param string $cookie Authentication cookie header.
     * @param int $bookid Publication ID.
     * @param string $page Page number, page range or empty string for the whole book.
     * @return array|null Validated URL or null on failure.
     */
    public static function get_links(string $cookie, int $bookid, string $page) {

        if (empty($cookie) || empty($bookid)) {
            return null;
        }
        // Validate the requested pages.
        $pagesarray = [];
        $bookpages = static::get_book_fields($cookie, $bookid, ['pages']);
        if (!is_array($bookpages) || !isset($bookpages[0]['pages']) || !is_numeric($bookpages[0]['pages'])) {
            return null;
        }
        $totalbookpages = intval($bookpages[0]['pages']);
        if ($totalbookpages <= 0) {
            return null;
        }

        if (empty($page)) {
            // An empty page selection requests the whole book.
            $pagesarray = [
                'from' => 1,
                'to' => $totalbookpages,
            ];
        }

        if (is_numeric($page) && $page != 0) {
            // Select a single page.
            $page = intval($page);
            if ($page > $totalbookpages) {
                $page = $totalbookpages;
            }

            $pagesarray = [
                'from' => $page,
                'to' => $page,
            ];
        }

        if (mb_strpos($page, '-') !== false) {
            // Parse the requested page range.
            $pages = explode('-', $page);
            if (count($pages) != 2 || !is_numeric($pages[0]) || !is_numeric($pages[1])) {
                // Use the whole book when the range is malformed.
                $pagesarray = [
                    'from' => 1,
                    'to' => $totalbookpages,
                ];
            } else {
                // Use the requested page range.
                $pagesarray = [
                    'from' => intval($pages[0]),
                    'to' => intval($pages[1]),
                ];
            }
        }

        $userdomain = get_config('biblioclubrubook', 'sandbox_domain_override');
        if (empty($userdomain)) {
            $userdomain = get_config('block_biblioclub_ru', 'domain');
        }
        $uid = static::get_user_id($cookie);
        if (empty($pagesarray)) {
            return null;
        }

        $paramsarray = array_merge(['id' => $bookid, 'type' => 'bk_v',
            'uid' => $uid, 'domen' => $userdomain], $pagesarray);

        $links = static::curl_request(static::$viewlinks, $cookie, [
            'links' => [$paramsarray],
        ]);

        if (empty($links) || !count($links)) {
            return null;
        }

        if (!isset($links[0]['links']) || !is_array($links[0]['links'])) {
            return null;
        }
        $url = \mod_biblioclubrubook\local\output_safety::library_url($links[0]['links']['url'] ?? null);
        return $url === '' ? null : ['url' => $url];
    }
}
