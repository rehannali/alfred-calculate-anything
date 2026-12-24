<?php

namespace Workflow\Tools;

use DateTimeZone;
use Carbon\Carbon as Date;
use Workflow\CalculateAnything as CalculateAnything;

class Time extends CalculateAnything implements CalculatorInterface
{
    private $query;
    private $lang;
    private $keywords;
    private $timezone;
    private $display_formats;
    private $display_language;

    /**
     * Construct
     */
    public function __construct($query)
    {
        // "0" is the unix epoch, not an empty query
        $this->query = ($query !== '' && $query !== null ? $query : 'now');
        if ($this->isTimestamp($this->query)) {
            $this->query = (int) $this->query;
        }

        $this->lang = $this->getTranslation('time');
        $this->keywords = $this->getKeywords('time');
        $this->timezone = $this->resolveTimezone($this->getSetting('time_zone', ''));
        $this->display_formats = $this->getSetting('time_format', [self::DEFAULT_DATE_FORMAT]);
        $this->display_language = $this->getSetting('language', 'en_EN');
    }


    /**
     * shouldProcess
     *
     * @param string $query
     * @param integer $strlenght
     * @return bool
     */
    public function shouldProcess(int $strlenght = 0)
    {
        // a timestamp can be short: 0 is the unix epoch
        return $strlenght >= 3 || is_numeric($this->query);
    }


    /**
     * Process query
     *
     * @return string|array
     */
    public function processQuery()
    {
        // Carbon uses language codes, es_ES becomes es
        Date::setLocale(strtolower(explode('_', $this->display_language)[0]));

        if (!$this->shouldProcess(strlen($this->query))) {
            return false;
        }

        // Timezones are detected on the query as typed, the language
        // keywords would change city names like Indianapolis
        $zoned = $this->timezoneConversion($this->query);
        if ($zoned !== false) {
            return $this->output($zoned);
        }

        // From user lang to en_us so time conversion
        // is able to understand some words
        $query = $this->translateDate($this->query);
        $data = $this->extractQueryData($query);

        return $this->output($data);
    }


    /**
     * Output
     * build the output the way
     * it should be displayed by Alfred
     *
     * @param array $result
     * @return array
     */
    public function output($processed)
    {
        $strings = $this->lang;
        $items = [];

        if (!$processed) {
            $items[] = [
                'title' => '...',
                'subtitle' => $strings['notvalid_subtitle'],
                'valid' => false,
            ];
            return $items;
        }

        if (isset($processed['items'])) {
            return $processed['items'];
        }

        $instance = (isset($processed['instance']) ? $processed['instance'] : false);

        if (!$instance) {
            $items[] = [
                'title' => $processed['title'],
                'subtitle' => $processed['subtitle'],
                'arg' => $processed['val'],
            ];
            return $items;
        }


        foreach ($this->display_formats as $format) {
            $format = trim($format);
            $date = $instance->translatedFormat($format);
            $items[] = [
                'title' => $date,
                'subtitle' => isset($processed['zone']) ? $processed['zone'] : sprintf($strings['format_subtitle'], $format),
                'arg' => $date
            ];
        }

        if ($this->query !== 'now' && empty($processed['is_now'])) {
            // Compare at second precision, "now" is read slightly after the
            // query date so "+15 days" would show 14 days, 23:59:59
            $now = Date::now()->startOfSecond();
            $target = $instance->copy()->startOfSecond();
            if ($now > $target) {
                $count = $target->diffForHumans();
            } else {
                $count = $target->timespan($now);
            }

            $items[] = [
                'title' => $count,
                'subtitle' => "Timespan",
                'arg' => $count,
            ];
        }

        $items[] = [
            'title' => $instance->getTimestamp(),
            'subtitle' => "Timestamp",
            'arg' => $instance->getTimestamp()
        ];

        // same milliseconds as the "v" date character, which truncates
        $milliseconds = (string) ($instance->getTimestamp() * 1000 + (int) $instance->format('v'));
        $items[] = [
            'title' => $milliseconds,
            'subtitle' => "Timestamp (ms)",
            'arg' => $milliseconds
        ];

        return $items;
    }



    /**
     * Extract query data
     * extract the values from and to
     * from the query typed by the user
     * it returns from, to and amount
     */
    private function extractQueryData($query)
    {
        $data = [];
        $strings = $this->lang;

        // handle two dates like: 25 December, 2019 - 31 December, 2019
        if (strpos($query, ' - ') !== false) {
            $data = str_replace(' - ', '|', $query);
            $data = explode('|', $data);
            $data = array_filter($data);

            if (count($data) == 2) {
                $time1 = $this->getDate(trim($data[0]));
                $time2 = $this->getDate(trim($data[1]));
                $subtitle = sprintf($strings['difference_subtitle'], $time1, $time2);

                if ($time1 && $time2) {
                    return [
                        'title' => $time1->timespan($time2),
                        'val' => $time1->timespan($time2),
                        'subtitle' => $subtitle,
                    ];
                }

                return false;
            }
        }

        // Handle Until
        if ($until = $this->dateIsUntill($query)) {
            $utime = $until['time'];
            $unit = $until['get'];
            $now = $this->getDate('now');
            $target = $this->getDate($utime);
            if (!$now || !$target) {
                return false;
            }

            $count = $this->timesDifference('now', $utime, $unit);
            $past = $target < $now;
            $label = $count == 1 ? rtrim($unit, 's') : $unit;
            $subtitle = sprintf($strings[$past ? 'since_subtitle' : 'until_subtitle'], $unit, $utime);

            $items = [[
                'title' => $this->translateWords($this->formatNumber($count, 0) . ' ' . $label),
                'subtitle' => $this->translateWords($subtitle),
                'arg' => $count,
            ]];

            // the full breakdown: 5 days, 22 hours, 44 minutes, 7 seconds
            $from = $now->copy()->startOfSecond();
            $to = $target->copy()->startOfSecond();
            if ($from != $to) {
                $span = $past ? $from->timespan($to) : $to->timespan($from);
                $items[] = [
                    'title' => $span,
                    'subtitle' => $this->translateWords($subtitle),
                    'arg' => $span,
                ];
            }

            return ['items' => $items];
        }

        // Handle End of
        if ($endof = $this->dateIsEndOf($query)) {
            $end = $this->getDate($endof);
            if ($end) {
                return [
                    'instance' => $end
                ];
            }

            return false;
        }

        // Handle Start of
        if ($startof = $this->dateIsStartOf($query)) {
            $start = $this->getDate($startof);
            if ($start) {
                return [
                    'instance' => $start
                ];
            }

            return false;
        } elseif ($this->isTimestamp($query)) {
            $query = (int) $query;
        }

        $processed = $this->getDate($query);
        if ($processed) {
            return [
                'instance' => $processed
            ];
        }

        return false;
    }


    /**
     * Translate on begin
     * given a query like
     * +30 días
     * it need to be converted to
     * +30 days so the code can understand it
     *
     * @param string $query
     * @return string
     */
    public function translateDate($query)
    {
        $strs = $this->lang;

        if ($query == 'time') {
            return 'now';
        }

        if (is_numeric($query) || empty($strs)) {
            return $query;
        }

        $query = $this->removeAccents(mb_strtolower($query, 'UTF-8'));
        $keys = $this->keywords;
        foreach ($keys as $k => $value) {
            if (is_array($value)) {
                continue;
            }
            $query = str_replace($this->removeAccents($k), $value, $query);
        }

        // Translated words back to english, whole words only so
        // "dagar" is not turned into "dayar" by the shorter "dag"
        $reverse = [];
        foreach ($strs as $key => $value) {
            if (is_string($value) && !str_contains($value, ' ') && !str_contains($value, '%')) {
                $reverse[$this->removeAccents(mb_strtolower($value, 'UTF-8'))] = $key;
            }
        }

        return preg_replace_callback('/[\p{L}]+/u', function ($m) use ($reverse) {
            return isset($reverse[$m[0]]) ? $reverse[$m[0]] : $m[0];
        }, $query);
    }


    /**
     * Timezone conversion
     * 3pm PST, 15:00 PST to CET, 15 PST, now in Tokyo, UTC
     *
     * @param string $query
     * @return array|false
     */
    private function timezoneConversion($query)
    {
        $query = trim(preg_replace('/\s+/', ' ', mb_strtolower($query, 'UTF-8')));
        $stop = '(?:to|in|a|en|till|i|naar)';
        $source = null;
        $target = null;

        // target zone: "... to cet", "... in tokyo", "in tokyo"
        if (preg_match('/^(?:(.*?) )?' . $stop . ' (.+)$/u', $query, $m) && ($zone = $this->resolveZone($m[2]))) {
            $target = $zone;
            $query = isset($m[1]) ? trim($m[1]) : '';
        }

        // source zone: the last one to three words, "3pm new york"
        $words = $query === '' ? [] : explode(' ', $query);
        for ($n = min(3, count($words)); $n >= 1; $n--) {
            $zone = $this->resolveZone(implode(' ', array_slice($words, -$n)));
            if ($zone) {
                $source = $zone;
                $query = trim(implode(' ', array_slice($words, 0, -$n)));
                break;
            }
        }

        if (!$source && !$target) {
            return false;
        }

        $translated = $query === '' ? 'now' : trim($this->translateDate($query));
        $is_now = $translated === 'now';
        $local = new DateTimeZone($this->timezone);
        $from = $source ?: $local;
        // "utc" alone shows the current time in that zone
        $to = $target ?: ($is_now ? $source : $local);

        $time = $is_now ? 'now' : $this->normalizeClock($translated);
        try {
            $date = $this->fromTimestamp($time, $from) ?: new Date($time, $from);
        } catch (\Throwable $th) {
            return false;
        }

        $converted = $date->copy()->setTimezone($to);
        $name = $this->zoneName($to);
        $abbreviation = $converted->format('T');
        $label = $name === $abbreviation ? $name : sprintf($this->lang['zone_subtitle'], $name, $abbreviation);
        if (!$is_now || $target) {
            $label = sprintf($this->lang['zone_from_subtitle'], $label, $this->zoneName($from) . ' ' . $date->format('H:i T'));
        }

        return ['instance' => $converted, 'zone' => $label, 'is_now' => $is_now];
    }


    /**
     * Normalize clock times
     * 15 becomes 15:00 and 15.30 becomes 15:30
     *
     * @param string $time
     * @return string|int
     */
    private function normalizeClock($time)
    {
        $time = trim($time);
        // an hour, "15 pst", is checked before timestamps
        if (preg_match('/^\d{1,2}$/', $time)) {
            return $time . ':00';
        }
        if ($this->isTimestamp($time)) {
            return (int) $time;
        }
        return preg_replace('/\b(\d{1,2})\.(\d{2})\b/', '$1:$2', $time);
    }


    /**
     * Readable name of a timezone
     *
     * @param DateTimeZone $zone
     * @return string
     */
    private function zoneName(DateTimeZone $zone)
    {
        $name = $zone->getName();
        if (str_contains($name, '/')) {
            $parts = explode('/', $name);
            return str_replace('_', ' ', end($parts));
        }
        return $name === 'UTC' ? 'UTC' : 'UTC' . $name;
    }


    /**
     * Resolve a timezone from an abbreviation,
     * UTC offset or city name
     *
     * @param string $value
     * @return DateTimeZone|null
     */
    private function resolveZone($value)
    {
        $value = trim(mb_strtolower($value, 'UTF-8'));
        if ($value === '' || is_numeric($value)) {
            return null;
        }

        // Abbreviations map to the region so daylight saving is applied
        $abbreviations = [
            'utc' => 'UTC', 'gmt' => 'UTC', 'z' => 'UTC', 'zulu' => 'UTC',
            'pst' => 'America/Los_Angeles', 'pdt' => 'America/Los_Angeles', 'pt' => 'America/Los_Angeles',
            'mst' => 'America/Denver', 'mdt' => 'America/Denver', 'mt' => 'America/Denver',
            'cst' => 'America/Chicago', 'cdt' => 'America/Chicago', 'ct' => 'America/Chicago',
            'est' => 'America/New_York', 'edt' => 'America/New_York', 'et' => 'America/New_York',
            'akst' => 'America/Anchorage', 'akdt' => 'America/Anchorage', 'hst' => 'Pacific/Honolulu',
            'ast' => 'America/Halifax', 'adt' => 'America/Halifax', 'nst' => 'America/St_Johns',
            'brt' => 'America/Sao_Paulo',
            'bst' => 'Europe/London', 'wet' => 'Europe/Lisbon', 'cet' => 'Europe/Paris', 'cest' => 'Europe/Paris',
            'eet' => 'Europe/Athens', 'eest' => 'Europe/Athens', 'msk' => 'Europe/Moscow',
            'sast' => 'Africa/Johannesburg', 'pkt' => 'Asia/Karachi', 'ist' => 'Asia/Kolkata',
            'npt' => 'Asia/Kathmandu', 'ict' => 'Asia/Bangkok', 'wib' => 'Asia/Jakarta',
            'sgt' => 'Asia/Singapore', 'hkt' => 'Asia/Hong_Kong', 'pht' => 'Asia/Manila',
            'jst' => 'Asia/Tokyo', 'kst' => 'Asia/Seoul', 'awst' => 'Australia/Perth',
            'acst' => 'Australia/Adelaide', 'acdt' => 'Australia/Adelaide',
            'aest' => 'Australia/Sydney', 'aedt' => 'Australia/Sydney',
            'nzst' => 'Pacific/Auckland', 'nzdt' => 'Pacific/Auckland',
        ];

        // Cities that are not timezone names
        $cities = [
            'san francisco' => 'America/Los_Angeles', 'seattle' => 'America/Los_Angeles', 'las vegas' => 'America/Los_Angeles',
            'san diego' => 'America/Los_Angeles', 'portland' => 'America/Los_Angeles', 'salt lake city' => 'America/Denver',
            'austin' => 'America/Chicago', 'dallas' => 'America/Chicago', 'houston' => 'America/Chicago',
            'boston' => 'America/New_York', 'washington' => 'America/New_York', 'miami' => 'America/New_York',
            'atlanta' => 'America/New_York', 'philadelphia' => 'America/New_York', 'montreal' => 'America/Toronto',
            'rio de janeiro' => 'America/Sao_Paulo', 'munich' => 'Europe/Berlin', 'frankfurt' => 'Europe/Berlin',
            'hamburg' => 'Europe/Berlin', 'barcelona' => 'Europe/Madrid', 'milan' => 'Europe/Rome',
            'geneva' => 'Europe/Zurich', 'manchester' => 'Europe/London', 'edinburgh' => 'Europe/London',
            'st petersburg' => 'Europe/Moscow', 'abu dhabi' => 'Asia/Dubai', 'mumbai' => 'Asia/Kolkata',
            'delhi' => 'Asia/Kolkata', 'new delhi' => 'Asia/Kolkata', 'bangalore' => 'Asia/Kolkata',
            'bengaluru' => 'Asia/Kolkata', 'chennai' => 'Asia/Kolkata', 'hyderabad' => 'Asia/Kolkata',
            'lahore' => 'Asia/Karachi', 'islamabad' => 'Asia/Karachi', 'beijing' => 'Asia/Shanghai',
            'shenzhen' => 'Asia/Shanghai', 'osaka' => 'Asia/Tokyo', 'kyoto' => 'Asia/Tokyo',
            'hanoi' => 'Asia/Bangkok', 'canberra' => 'Australia/Sydney', 'wellington' => 'Pacific/Auckland',
            'cape town' => 'Africa/Johannesburg',
        ];

        if (isset($abbreviations[$value])) {
            return new DateTimeZone($abbreviations[$value]);
        }
        if (isset($cities[$value])) {
            return new DateTimeZone($cities[$value]);
        }

        // UTC+5, GMT-3, UTC+5:30, +05:30
        if (preg_match('/^(?:utc|gmt)? ?([+-])(\d{1,2})(?::?(\d{2}))?$/', $value, $m) && (int) $m[2] <= 14) {
            return new DateTimeZone(sprintf('%s%02d:%02d', $m[1], $m[2], isset($m[3]) ? $m[3] : 0));
        }

        // IANA names: tokyo, new york, america/new_york
        $needle = str_replace(' ', '_', $value);
        foreach (\DateTimeZone::listIdentifiers() as $identifier) {
            $lower = strtolower($identifier);
            $parts = explode('/', $lower);
            if ($lower === $needle || (count($parts) > 1 && end($parts) === $needle)) {
                return new DateTimeZone($identifier);
            }
        }

        return null;
    }


    /**
     * Resolve timezone
     * use the configured timezone, otherwise the one
     * set in macOS instead of a hardcoded zone
     *
     * @param string $configured
     * @return string
     */
    private function resolveTimezone($configured)
    {
        $candidates = [$configured];

        // macOS: /etc/localtime -> /var/db/timezone/zoneinfo/Asia/Karachi
        $link = @readlink('/etc/localtime');
        if ($link && preg_match('/zoneinfo\/(.+)$/', $link, $m)) {
            $candidates[] = $m[1];
        }

        $candidates[] = getenv('TZ');
        $candidates[] = ini_get('date.timezone');

        foreach ($candidates as $zone) {
            if (empty($zone) || $zone === 'none') {
                continue;
            }
            try {
                new DateTimeZone($zone);
                return $zone;
            } catch (\Throwable $th) {
                continue;
            }
        }

        return 'UTC';
    }


    /**
     * Remove accents
     * días becomes dias so keywords and
     * date parsing work with or without accents
     *
     * @param string $text
     * @return string
     */
    private function removeAccents($text)
    {
        if (class_exists('Normalizer')) {
            $normalized = \Normalizer::normalize($text, \Normalizer::FORM_D);
            if ($normalized !== false) {
                return preg_replace('/\p{Mn}/u', '', $normalized);
            }
        }

        $ascii = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text);
        return $ascii !== false ? str_replace(["'", '`', '^', '~', '"'], '', $ascii) : $text;
    }


    /**
     * Translate words
     * translate whole unit and month words
     * for example days to días
     *
     * @param string $text
     * @return string
     */
    private function translateWords($text)
    {
        $strings = $this->lang;
        return preg_replace_callback('/\b[a-z]+\b/i', function ($m) use ($strings) {
            $word = strtolower($m[0]);
            return (isset($strings[$word]) && is_string($strings[$word]) && !str_contains($strings[$word], ' '))
                ? $strings[$word]
                : $m[0];
        }, $text);
    }


    /**
     * Get date instance
     * return a date instance with
     * the specified time
     *
     * @param string $time
     * @return object
     */
    private function getDate($time = 'now')
    {
        $d = false;

        // PHP reads "25 December, 2021" as 25 December at 20:21 of
        // the current year, drop the comma so the year is kept
        if (is_string($time)) {
            $time = preg_replace('/\b(\d{1,2}\s+[a-z]+),\s*(\d{4})\b/i', '$1 $2', $time);

            // 31/12/2021 can only be day first, use dashes so PHP reads it as d-m-Y
            $time = preg_replace_callback('/\b(\d{1,2})\/(\d{1,2})\/(\d{4})\b/', function ($m) {
                return ((int)$m[1] > 12 && (int)$m[2] <= 12) ? "{$m[1]}-{$m[2]}-{$m[3]}" : $m[0];
            }, $time);
        }

        try {
            $tz = new DateTimeZone($this->timezone);
            $d = $this->fromTimestamp($time, $tz);
            if (!$d) {
                $d = new Date($time, $tz);
            }
        } catch (\Throwable $th) {
            // Printing here would corrupt the JSON returned to Alfred
            $d = false;
        }
        return $d;
    }

    /**
     * Time diffrence
     * get the time difference between
     * to dates in the specified format
     *
     * @param string $time1
     * @param string $time2
     * @param string $format
     * @return string
     */
    public function timesDifference($time1, $time2, $format = 'hours')
    {
        $time1 = $this->getDate($time1);
        $time2 = $this->getDate($time2);

        if (!$time1 || !$time2) {
            return false;
        }

        // days and weeks count calendar days: on 24 December there is
        // 1 day until 25 December, whatever the time
        if ($format == 'days' || $format == 'weeks') {
            $days = (int) abs($time1->copy()->startOfDay()->diffInDays($time2->copy()->startOfDay()));
            return $format == 'weeks' ? intdiv($days, 7) : $days;
        }

        $seconds = abs($time2->getTimestamp() - $time1->getTimestamp());
        if ($format == 'hours') {
            return intdiv($seconds, 3600);
        }
        if ($format == 'minutes') {
            return intdiv($seconds, 60);
        }
        if ($format == 'seconds') {
            return $seconds;
        }
        if ($format == 'milliseconds') {
            return (int) abs($time1->diffInMilliseconds($time2));
        }
        if ($format == 'microseconds') {
            return (int) abs($time1->diffInMicroseconds($time2));
        }

        return false;
    }


    /**
     * Date from a timestamp
     * the unit is detected from the number of digits: up to 11 are
     * seconds, 12 to 14 milliseconds, 15 to 17 microseconds and 18 to 19
     * nanoseconds. Seconds can have decimals: 1577836800.123
     *
     * @param mixed $value
     * @param DateTimeZone $tz
     * @return Date|false false when the value is not a timestamp
     */
    private function fromTimestamp($value, DateTimeZone $tz)
    {
        $value = trim((string) $value);
        if (!preg_match('/^(-?)(\d{1,19})(?:\.(\d+))?$/', $value, $m)) {
            return false;
        }

        [$sign, $digits] = [$m[1], $m[2]];
        $fraction = isset($m[3]) ? $m[3] : '';
        $length = strlen(ltrim($digits, '0'));

        // decimals only make sense on seconds
        if ($fraction !== '' && $length > 11) {
            return false;
        }

        $shift = $length >= 18 ? 9 : ($length >= 15 ? 6 : ($length >= 12 ? 3 : 0));
        if ($shift > 0) {
            $fraction = substr($digits, -$shift);
            $digits = substr($digits, 0, -$shift);
        }

        // split as strings so no precision is lost to floats
        $micro = substr(str_pad($fraction, 6, '0'), 0, 6);
        $date = Date::createFromFormat('U.u', ($digits === '' ? '0' : $digits) . '.' . $micro, 'UTC');
        if (!$date) {
            return false;
        }
        if ($sign === '-') {
            $date = Date::createFromTimestampUTC(-1 * (float) ($digits . '.' . $micro));
        }

        return $date->setTimezone($tz);
    }


    /**
     * Is timestamp
     * check if passed query is timestamp
     *
     * @param mixed $timestamp
     * @return boolean
     */
    public function isTimestamp($timestamp)
    {
        if (!is_numeric($timestamp)) {
            return false;
        }
        return ((string) (int) $timestamp === $timestamp)
            && ($timestamp <= PHP_INT_MAX)
            && ($timestamp >= ~PHP_INT_MAX);
    }


    /**
     * Time Until
     * check if query ia a until query
     *
     * @param string $time
     * @return mixed
     */
    private function dateIsUntill($time)
    {
        $keys = $this->timeKeywordsRegex('until');

        // "until 31 december" without a unit defaults to days
        if (preg_match('/^' . $keys . ' (.+)/i', $time, $matches)) {
            $time = 'days ' . $time;
        }

        preg_match('/\w+ ' . $keys . ' .*/i', $time, $matches);

        if (!$matches || empty($matches)) {
            return false;
        }

        $time = preg_replace('/ ' . $keys . ' /i', '|', $time);
        $time = explode('|', $time);
        $time = array_filter($time);

        $k = (isset($time[0]) && !empty($time[0]) ? strtolower(trim($time[0])) : false);
        $date = (isset($time[1]) && !empty($time[1]) ? $time[1] : false);
        $units = [
            'w' => 'weeks', 'wk' => 'weeks', 'wks' => 'weeks', 'week' => 'weeks', 'weeks' => 'weeks',
            'd' => 'days', 'day' => 'days', 'days' => 'days',
            'h' => 'hours', 'hr' => 'hours', 'hrs' => 'hours', 'hour' => 'hours', 'hours' => 'hours',
            'm' => 'minutes', 'min' => 'minutes', 'mins' => 'minutes', 'minute' => 'minutes', 'minutes' => 'minutes',
            's' => 'seconds', 'sec' => 'seconds', 'secs' => 'seconds', 'second' => 'seconds', 'seconds' => 'seconds',
            'seg' => 'seconds', 'segs' => 'seconds',
        ];

        if (!isset($units[$k]) || !$date) {
            return false;
        }

        return ['get' => $units[$k], 'time' => $date];
    }


    /**
     * Time end of
     * check if query ia a until query end
     *
     * @param string $time
     * @return mixed
     */
    private function dateIsEndOf($time)
    {
        $keys = $this->timeKeywordsRegex('end of');
        preg_match('/^' . $keys . ' .*/i', $time, $matches);

        if (!$matches || empty($matches)) {
            return false;
        }

        $time = preg_replace('/^' . $keys . '/i', '', $time);
        $time = trim($time);
        if ($time == 'year') {
            $year = $this->getDate()->format('Y');
            $time = $year . '-12-31 23:59:59';
        } elseif (is_numeric($time) && strlen($time) == 4) {
            $time = $time . '-12-31 23:59:59';
        }
        return $time;
    }


    /**
     * Time start of
     * check if query ia a until query start
     *
     * @param string $time
     * @return mixed
     */
    private function dateIsStartOf($time)
    {
        $keys = $this->timeKeywordsRegex('start of');
        preg_match('/^' . $keys . ' .*/i', $time, $matches);

        if (!$matches || empty($matches)) {
            return false;
        }

        $time = preg_replace('/^' . $keys . '/i', '', $time);
        $time = trim($time);
        if ($time == 'year') {
            $time = 'first day of January this year';
        } else {
            if (is_numeric($time) && strlen($time) == 4) {
                $time = $time . '-01-01';
            }
        }

        return $time;
    }


    /**
     * Time keywords
     * some keywords used to
     * trigger diferent actions
     *
     * @param string $check
     * @return mixed
     */
    private function timeKeywords($check = '')
    {
        $data = [
            'until' => ['hasta'],
            'between' => ['entre'],
            'start of' => ['inicio de'],
            'end of' => ['fin de'],
        ];

        // Add the words from the language keywords file, both
        // 'until' => ['hasta'] and 'tills' => ['until'] are supported
        foreach ((array) $this->keywords as $key => $value) {
            if (!is_array($value) || $key === 'stop_words') {
                continue;
            }
            if (isset($data[$key])) {
                $data[$key] = array_merge($data[$key], $value);
            } elseif (isset($value[0]) && isset($data[$value[0]])) {
                $data[$value[0]][] = $key;
            }
        }

        foreach ($data as $key => $words) {
            $words = array_map(function ($word) {
                return preg_quote($this->removeAccents(mb_strtolower($word, 'UTF-8')), '/');
            }, $words);
            $data[$key] = array_values(array_unique(array_diff($words, [$key])));
        }

        if (isset($data[$check])) {
            return $data[$check];
        }

        return $data;
    }


    /**
     * Regex
     * create a regex based on the keywords
     *
     * @param string $check
     * @return string
     */
    private function timeKeywordsRegex($check)
    {
        $keys = $this->timeKeywords($check);
        $params = implode('|', array_values($keys));
        return '(' . $check . '|' . $params . ')';
    }
}
