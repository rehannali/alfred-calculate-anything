<?php

namespace Workflow;

use Workflow\Tools\Percentage;
use Workflow\Tools\Cryptocurrency;
use Workflow\Tools\Currency;
use Workflow\Tools\PXEmRem;
use Workflow\Tools\Units;
use Workflow\Tools\Vat;
use Workflow\Tools\Time;
use Workflow\Tools\DataStorage;
use Workflow\Tools\Color;
use Workflow\Tools\Numbers;
use Workflow\Tools\Scientific;

class CalculateAnything
{
    protected static $translations;
    protected static $langKeywords;
    protected static $percentageCalculator;
    protected static $cryptocurrencyCalculator;
    protected static $currencyCalculator;
    protected static $pxemremCalculator;
    protected static $unitsCalculator;
    protected static $vatCalculator;
    protected static $dataStorageCalculator;
    protected static $colorCalculator;
    protected static $settings;
    const DEFAULT_DATE_FORMAT = 'l, j F Y, g:i a';
    protected static $updater;
    protected static $_query;
    protected static $settingsArgs = [
        'language',
        'base_currency',
        'coinmarket_apikey',
        'fixer_apikey',
        'fixer_apisource',
        'time_format',
        'time_zone',
        'vat_percentage',
        'locale_currency',
        'decimal_separator',
        'currency_cache_hours',
        'currency_decimals',
        'base_pixels',
        'cryptocurrency_cache_hours',
        'custom_cryptocurrencies',
        'datastorage_force_binary',
        'decimals',
    ];
    // new settings for Alfred 5
    protected static $settingsArgsV5 = [
        'language',
        'decimals',
        'decimal_separator',
        'number_output_format',
        'timezone',
        'base_currencies',
        'apikey_fixer',
        'apikey_coinmarket',
        'currency_decimals',
        'crypto_decimals',
        'currency_cache_hours',
        'cryptocurrency_cache_hours',
        'datastorage_force_binary',
        'vat_value',
        'date_format',
        'date_format_preset',
        'angle_unit',
        'pixels_base',
    ];

    /**
     * Construct
     */
    public function __construct($query = '')
    {
        self::$settings = $this->loadSettings();
        self::$translations = \Alfred\getTranslation('', $this->getSetting('language'));
        self::$langKeywords = $this->getExtraKeywords();
        self::$_query = $query;
    }


    /**
     * Process initial query
     *
     * @return boolean|array
     */
    public function processQuery()
    {
        $query = $this->getQuery();
        if (empty($query)) {
            $query = 'now';
        }

        $query = $this->expandScientificNotation($query);
        self::$_query = $query;

        $lenght = strlen($query);
        // For all calculators that do not require a keyword
        // the passed query must have at least 3 characters
        // being the first one a number
        // short queries are ignored, except factorials like 5!
        $too_short = $lenght < 3 && !preg_match('/^\d+!$/', $query);
        if ($too_short || ($query[0] !== '-' && !is_numeric($query[0])) || ($query[0] === '-' && !is_numeric($query[1]))) {
            return false;
        }

        self::$percentageCalculator = new Percentage($query);
        self::$currencyCalculator = new Currency($query);
        self::$cryptocurrencyCalculator = new Cryptocurrency($query);
        self::$pxemremCalculator = new PXEmRem($query);
        self::$unitsCalculator = new Units($query);
        self::$vatCalculator = new Vat($query);
        self::$dataStorageCalculator = new DataStorage($query);

        // Process query
        $processed = $this->processByType();

        return $processed;
    }


    /**
     * Process the query
     * checking before if query type
     * it's supported
     *
     * @return mixed
     */
    private function processByType()
    {
        $query = $this->getQuery();
        $lenght = strlen($query);
        $percentages = self::$percentageCalculator;
        $cryptocurrency = self::$cryptocurrencyCalculator;
        $currency = self::$currencyCalculator;
        $pxemrem = self::$pxemremCalculator;
        $units = self::$unitsCalculator;
        $vat = self::$vatCalculator;
        $datastorage = self::$dataStorageCalculator;
        $processed = [];

        if ($units->shouldProcess($lenght)) {
            return $units->processQuery();
        }

        // Number bases and scales: 255 to hex, 2.5 crore, 15 lakh to million
        $numbers = new Numbers($query);
        if ($numbers->shouldProcess($lenght)) {
            return $numbers->processQuery();
        }

        // Math with functions, powers or constants: 2^10, 5!, 2pi, 10 + sqrt(16)
        $scientific = new Scientific($query);
        if ($scientific->shouldProcess($lenght)) {
            return $scientific->processQuery();
        }

        // Amount suffixes before a currency: 10M EUR in USD, 2.5k usd
        $expanded = $this->expandAmountSuffix($query);
        if ($expanded) {
            $suffixed_currency = new Currency($expanded);
            if ($suffixed_currency->shouldProcess(strlen($expanded))) {
                return $suffixed_currency->processQuery();
            }
            $suffixed_crypto = new Cryptocurrency($expanded);
            if ($suffixed_crypto->shouldProcess(strlen($expanded))) {
                return $suffixed_crypto->processQuery();
            }
        }

        if ($percentages->shouldProcess($lenght)) {
            return $percentages->processQuery();
        }

        if ($pxemrem->shouldProcess($lenght)) {
            return $pxemrem->processQuery();
        }

        if ($vat->shouldProcess($lenght)) {
            return $vat->processQuery();
        }

        if ($datastorage->shouldProcess($lenght)) {
            return $datastorage->processQuery();
        }

        if ($currency->shouldProcess($lenght)) {
            return $currency->processQuery();
        }

        if ($cryptocurrency->shouldProcess($lenght)) {
            return $cryptocurrency->processQuery();
        }

        return $processed;
    }


    /**
     * Expand scientific notation
     * 1e-5m to cm becomes 0.00001m to cm
     *
     * @param string $query
     * @return string
     */
    public function expandScientificNotation($query)
    {
        return preg_replace_callback('/^(-?\d+(?:[.,]\d+)?)e([+-]?\d{1,3})/i', function ($m) {
            $mantissa = str_replace(',', '.', $m[1]);
            $number = (float) ($mantissa . 'e' . $m[2]);
            $decimals = max(0, -((int) floor(log10(abs($number) ?: 1))) + 14);
            $plain = rtrim(rtrim(sprintf('%.' . min($decimals, 40) . 'F', $number), '0'), '.');
            if ($this->getSetting('decimal_separator', 'dot') === 'comma') {
                $plain = str_replace('.', ',', $plain);
            }
            return $plain;
        }, $query);
    }


    /**
     * Expand amount suffix
     * 10M EUR in USD becomes 10000000 EUR in USD, only used
     * when the rest of the query is a currency conversion
     *
     * @param string $query
     * @return string|false
     */
    public function expandAmountSuffix($query)
    {
        $multipliers = [
            'k' => 1e3, 'm' => 1e6, 'mn' => 1e6, 'mm' => 1e6, 'b' => 1e9, 'bn' => 1e9, 't' => 1e12, 'tn' => 1e12,
            'lakh' => 1e5, 'lakhs' => 1e5, 'lac' => 1e5, 'crore' => 1e7, 'crores' => 1e7, 'cr' => 1e7,
        ];
        $words = implode('|', array_keys($multipliers));

        if (!preg_match('/^(\d[\d.,]*) ?(' . $words . ') (.+)$/i', $query, $m)) {
            return false;
        }

        $amount = $this->cleanupNumber($m[1]) * $multipliers[strtolower($m[2])];
        $plain = rtrim(rtrim(sprintf('%.6F', $amount), '0'), '.');
        if ($this->getSetting('decimal_separator', 'dot') === 'comma') {
            $plain = str_replace('.', ',', $plain);
        }

        return $plain . ' ' . $m[3];
    }


    /**
     * Process Vat
     * handle vat calculations
     *
     * @return array|bool
     */
    public function processVat()
    {
        $query = preg_replace('/[^\\d.,]+/', '', self::$_query);
        $vatCalculator = new Vat($query);
        $data = $vatCalculator->getVatOf($query);
        return $vatCalculator->output($data);
    }

    /**
     * Process Time
     * handle time calculations
     *
     * @return array|bool
     */
    public function processTime()
    {
        $timeCalculator = new Time(self::$_query);
        $data = $timeCalculator->processQuery();

        return $data;
    }


    /**
     * Process Math
     * expressions that start with a function: sin 30, sqrt(16)
     *
     * @return array|bool
     */
    public function processMath()
    {
        $calculator = new Scientific(self::$_query);
        return $calculator->processQuery();
    }


    /**
     * Process Color
     * handle color conversions
     *
     * @return array|bool
     */
    public function processColor()
    {
        $colorCalculator = new Color(self::$_query);
        $data = $colorCalculator->processQuery();

        return $data;
    }


    /**
     * Return a new instance
     * of a calculator
     *
     * @param string $id
     * @param string $query
     */
    public function getCalculator($id, $query = '')
    {
        $calculator = false;
        switch ($id) {
            case 'percentage':
                $calculator = new Percentage($query);
                break;
            case 'currency':
                $calculator = new Currency($query);
                break;
            case 'cryptocurrency':
                $calculator = new Cryptocurrency($query);
                break;
            case 'units':
                $calculator = new Units($query);
                break;
            case 'pxemrem':
                $calculator = new PXEmRem($query);
                break;
            default:
                # code...
                break;
        }

        return $calculator;
    }



    /**
     * Translations
     * get workflow translations
     *
     * @param string $key
     * @return array
     */
    public function getTranslation($key = '')
    {
        return self::$translations[$key];
    }

    /**
     * Translations get text
     * get workflow translation text
     *
     * @param string $key
     * @return string
     */
    public function getText($key)
    {
        $strings = $this->getTranslation('general');
        if (!is_array($strings) || !isset($strings[$key])) {
            return '';
        }
        return $strings[$key];
    }

    /**
     * Keywords
     * returns an array of keywords
     * that are used for natural language queries
     * this keywords is an array of key value pairs
     * the key is the keyword and the value is
     * the end result for example
     * 'Bitcoins' => 'BTC',
     * If the user types Bitcoins the code will
     * convert that word to BTC
     * so the user can write thinks like
     * minute, minutes, years, year, Kilometers, etc.
     * and the code will convert those words in the query
     *
     * @param string $key
     * @return array
     */
    protected function getKeywords($key = '')
    {
        return self::$langKeywords[$key];
    }

    /**
     * Get stop words
     * returns an array with all the stop
     * words of the current calculator,
     * this words are used to identify the composition
     * of the string and  then removed
     * for example in the query
     * 100 km to meters
     * to is a stop word, they can be safety removed
     *
     * @param string $key
     * @return array
     */
    protected function getStopWords($key = '')
    {
        return self::$langKeywords[$key]['stop_words'];
    }

    /**
     * Stop words string
     * a string formed by the stop
     * words, used in regex
     *
     * @param array $words
     * @param string|boolean $spaced
     * @return string
     */
    protected function getStopWordsString($words, $spaced = false)
    {
        if (is_string($words)) {
            $words = $this->getStopWords($words);
        }

        $sep = ($spaced ? ' | ' : '|');
        if (is_bool($spaced)) {
            $str = implode($sep, $words);
        }
        if (is_string($spaced)) {
            $w = [];
            foreach ($words as $word) {
                $w[] = sprintf($spaced, $word);
            }
            $str = implode('|', $w);
        }
        return '(' . $str . ')';
    }

    /**
     * Get query
     * return the query the user provided in
     *
     * @return string
     */
    protected function getQuery()
    {
        return self::$_query;
    }

    /**
     * Get settings
     * returns the workflow stored settings
     *
     * @return array
     */
    public function getSettings()
    {
        return self::$settings;
    }

    /**
     * Get setting
     * return a specific workflow setting
     *
     * @param string $name
     * @param mixed $default
     * @return mixed
     */
    public function getSetting($name, $default = null)
    {
        $settings = $this->getSettings();
        if (isset($settings[$name])) {
            if (empty($settings[$name]) && !is_null($default)) {
                return $default;
            }

            return $settings[$name];
        }

        if (!is_null($default)) {
            return $default;
        }

        return null;
    }


    /**
     * Load Settings
     * works for Alfred 4 settings
     * and the new settings for Alfred 5
     *
     * @return array
     */
    public function loadSettings()
    {
        // old Alfred v4 settings
        $settings = \Alfred\getVariables(self::$settingsArgs);


        if (\Alfred\getAlfredVersion() >= 5) {
            $new_settings = \Alfred\getVariables(self::$settingsArgsV5);

            $new_settings += ['language' => '', 'date_format' => ''];
            if (!empty($settings['language']) && $settings['language'] !== 'en_EN' && $new_settings['language'] !== 'en_EN') {
                $settings['language'] = $new_settings['language'];
            }
            if (empty($settings['language'])) {
                $settings['language'] = $new_settings['language'];
            }
            if (!empty($new_settings['timezone']) && $new_settings['timezone'] !== 'none') {
                $settings['time_zone'] = $new_settings['timezone'];
            }
            if (!empty($new_settings['base_currencies'])) {
                $settings['base_currency'] = str_replace(' ', '', $new_settings['base_currencies']);
                $settings['base_currency'] = explode(',', $settings['base_currency']);
            }
            if (!empty($new_settings['apikey_fixer'])) {
                $settings['fixer_apikey'] = $new_settings['apikey_fixer'];
            }
            if (!empty($new_settings['apikey_coinmarket'])) {
                $settings['coinmarket_apikey'] = $new_settings['apikey_coinmarket'];
            }
            if (!empty($new_settings['crypto_decimals'])) {
                $settings['crypto_decimals'] = $new_settings['crypto_decimals'];
            }
            if (!empty($new_settings['vat_value'])) {
                $settings['vat_percentage'] = $new_settings['vat_value'];
            }
            if (!empty($new_settings['pixels_base'])) {
                $settings['base_pixels'] = $new_settings['pixels_base'];
            }
            $date_formats = $this->dateFormats();
            if ($date_formats) {
                $settings['time_format'] = $date_formats;
            } elseif (empty($settings['time_format'])) {
                $settings['time_format'] = [self::DEFAULT_DATE_FORMAT];
            }
            if (!empty($new_settings['angle_unit'])) {
                $settings['angle_unit'] = $new_settings['angle_unit'];
            }
            if (!empty($new_settings['number_output_format'])) {
                $settings['number_output_format'] = $new_settings['number_output_format'];
            }
            if (!empty($new_settings['currency_decimals'])) {
                $settings['currency_decimals'] = $new_settings['currency_decimals'];
            }
        }

        return $settings;
    }



    /**
     * Date formats
     * the preset selected in the configuration, or the
     * custom date format when "Custom" is selected
     *
     * @return array empty when nothing is configured
     */
    private function dateFormats()
    {
        $preset = getenv('date_format_preset');
        if ($preset !== false && $preset !== '' && $preset !== 'custom') {
            return [$preset];
        }

        // Read the raw value, the variable helpers strip backslashes and
        // replace ~, both are valid in date formats: j \d\e F
        $custom = getenv('date_format');
        if ($custom === false || trim($custom) === '') {
            return [];
        }

        return array_values(array_filter(array_map('trim', explode('|', $custom)), 'strlen'));
    }


    /**
     * Escape words
     * dos some escape for regex match
     *
     * @param string $key
     * @return string
     */
    public function escapeKeywords($key)
    {
        $key = str_replace('+', '\+', $key);
        $key = str_replace('$', '\$', $key);
        $key = str_replace('/', '\/', $key);
        $key = str_replace('.', '\.', $key);
        return $key;
    }


    /**
     * Get extra keywords
     * keywords are a list of words in natural language
     * that teh user can use in the workflow, for example
     * a keywords can be bitcoins and it will be converted to BTC
     * or the keywords kilograms will be converted to kg
     * that way natural language can be used on queries
     *
     * @param string $key
     * @param string $lang
     * @return array
     */
    public function getExtraKeywords($key = '', $lang = '')
    {
        $default_lang = 'en_EN';
        $lang = (empty($lang) ? \Alfred\getVariable('language', $default_lang) : $lang);
        $file = \Alfred\getTranslationsPath($lang . '-keys.php');

        if (file_exists($file)) {
            $translations = include $file;

            // Return default lang if translation error
            if (!is_array($translations) || empty($translations)) {
                return $this->getExtraKeywords($key, $default_lang);
            }

            // If language is different
            // from english, also load the en keys
            // so they are global
            if ($lang !== $default_lang) {
                $translations = $this->mergeWithBaseKeywords($translations);
            }

            if (empty($key)) {
                return $translations;
            }

            if (isset($translations[$key])) {
                return $translations[$key];
            }

            return false;
        }

        return $this->getExtraKeywords($key, $default_lang);
    }


    public function mergeWithBaseKeywords($keywords)
    {
        $en_keys = include \Alfred\getTranslationsPath('en_EN-keys.php');
        foreach ($en_keys as $key => $value) {
            if (!isset($keywords[$key])) {
                $keywords[$key] = $value;
                continue;
            }

            foreach ($value as $k => $v) {
                if (isset($keywords[$key][$k]) && is_array($keywords[$key][$k])) {
                    $mul = array_merge($keywords[$key][$k], $v);
                    $keywords[$key][$k] = array_unique($mul);
                } elseif (!isset($keywords[$key][$k])) {
                    $keywords[$key][$k] = $v;
                }
            }
        }

        return $keywords;
    }

    /**
     * Translated keywords
     * Convert some keywords to
     * the actual value so you can use
     * natural language to make conversions
     *
     * For example:
     * 100¥ to $
     * Will be converted to
     * 100JPY to usd
     *
     * Still the user can be able
     * to write 100jpy to usd
     *
     * The keywords list can be found in
     * /lang/{lang}-keys.php
     *
     * @param boolean $unit
     * @return array|string
     */
    public function keywordTranslation($word = false, $keywordsArray = [])
    {
        $val = mb_strtolower($word, 'UTF-8');
        $keywords = $keywordsArray;

        if (!$val) {
            return $keywords;
        }

        // IF there's an exact match
        if (isset($keywordsArray[$val])) {
            return $keywordsArray[$val];
        }

        foreach ($keywords as $key => $value) {
            if (is_array($value)) {
                continue;
            }
            $key = $this->escapeKeywords($key);
            $val = preg_replace('/(^|\W)' . $key . '\b(\W|$)/i', ' ' . $value . ' ', $val);
        }

        $val = trim($val);
        $val = preg_replace('!\s+!', ' ', $val);

        return $val;
    }


    /**
     * Cached conversion
     *
     * @param string $id
     * @param string $from
     * @param string $to
     * @param string $value
     * @return void
     */
    public function cacheConversion($id, $from, $to, $value)
    {
        $dir = \Alfred\getDataPath('cache/' . $id);
        \Alfred\createDir($dir);

        $file = $dir . '/' . $from . '-' . $to . '.txt';
        $file = str_replace(' ', '\ ', $file);
        $command = "echo \"{$value}\" >> {$file}";
        shell_exec("{$command}");

        return true;
    }


    /**
     * Get cached conversion
     * return the cached rate
     *
     * @param string $from
     * @param string $to
     * @param int $cache_seconds
     * @return mixed
     */
    public function getCachedConversion($id, $from, $to, $cache_seconds)
    {
        $cache_dir = \Alfred\getDataPath('cache');

        \Alfred\createDir($cache_dir);

        $dir = \Alfred\getDataPath('cache/' . $id);
        $file = $dir . '/' . $from . '-' . $to . '.txt';

        \Alfred\createDir($dir);

        if (!file_exists($file)) {
            return false;
        }

        $updated = filemtime($file);
        $time = time() - $updated;

        if ($time > $cache_seconds) { // cache already expired
            return false;
        }

        $val = file_get_contents($file);
        if (empty($val)) {
            return false;
        }

        return $val;
    }


    /**
     * Do request
     * make a curl request
     *
     * @param string $to target url
     * @param array  $headers
     * @param string $method
     *
     * @return array|bool|string
     */
    public function doRequest($to, $headers = [], $method = 'GET')
    {
        if (!function_exists('curl_init')) {
            $message = $this->getText('curl_missing');
            return ['error' => !empty($message) ? $message : 'The PHP curl extension is not installed'];
        }

        $curl = curl_init();
        curl_setopt($curl, CURLOPT_URL, $to);
        curl_setopt($curl, CURLOPT_CUSTOMREQUEST, $method);
        curl_setopt($curl, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($curl, CURLOPT_RETURNTRANSFER, 1);
        curl_setopt($curl, CURLOPT_FAILONERROR, true);
        curl_setopt($curl, CURLOPT_SSL_VERIFYHOST, false);
        curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($curl, CURLOPT_HTTP_VERSION, CURL_HTTP_VERSION_1_1);

        $req = curl_exec($curl);

        if (curl_errno($curl)) {
            $error_msg = curl_error($curl);
            // print_r('CURL FAILED: request to ' . $to . ' failed, error was ' . $error_msg);
            $req = ['error' => $error_msg];
            return $req;
        }

        if (empty($req)) {
            // print_r('CURL EMPTY RESPONSE: request to ' . $to . ' returned empty ');
            $req = ['error' => 'CURL EMPTY RESPONSE'];
            return $req;
        }

        try {
            $req = json_decode($req, true);
        } catch (\Throwable $th) {
        }

        return $req;
    }


    /**
     * Cleanup number
     *
     * @param string $number
     * @return int
     */
    public function cleanupNumber(string $number)
    {
        $number = str_replace(' ', '', $number);

        if ($this->getSetting('decimal_separator', 'dot') === 'comma') {
            $number = str_replace('.', '', $number);
            $number = str_replace(',', '.', $number);
            return floatval($number);
        }

        return floatval(str_replace(',', '', $number));
    }

    /**
     * Unformat number
     * convert a number produced by formatNumber() back
     * to plain digits, e.g. "1.100,55" becomes "1100.55"
     * it follows the output format instead of the input
     * decimal separator used by cleanupNumber()
     *
     * @param string|int|float $formatted
     * @return string
     */
    public function unformatNumber($formatted)
    {
        if (!is_string($formatted)) {
            return $formatted;
        }

        switch ($this->getSetting('number_output_format', 'comma_dot')) {
            case 'dot_comma':
                $formatted = str_replace(['.', ','], ['', '.'], $formatted);
                break;
            case 'space_comma':
                $formatted = str_replace([' ', ','], ['', '.'], $formatted);
                break;
            default:
                $formatted = str_replace(',', '', $formatted);
                break;
        }

        return preg_replace('/[^0-9.\-]/', '', $formatted);
    }

    /**
     * Format number
     * handle number format for the multiple
     * converters and their specific rules
     * TODO: Remove single decimal when is 0 for example 100c f = 212.0 f
     *
     * @param int $number
     * @param int $custom_decimals
     * @param bool $round
     * @return int|float
     */
    public function formatNumber($number, $decimals = -1, $round = false)
    {
        if (!is_numeric($number)) {
            return $number;
        }

        // decimals from Alfred config are returned as strings
        if (gettype($decimals) === 'string') {
            $decimals = floatval($decimals);
        }
        $requested_decimals = $decimals;

        // Check if number is then parse as float value of that
        preg_match('/([-+]?[0-9]*\.?[0-9]+)([eE][-+]?[0-9]+)/s', $number, $matches);
        if (!empty($matches) && isset($matches[2])) {
            $number = floatval($number);
        }

        $output_format = $this->getSetting('number_output_format', 'comma_dot');

        switch ($output_format) {
            case 'dot_comma':
                $thousands_sep = '.';
                $decimal_point = ',';
                break;
            case 'space_comma':
                $thousands_sep = ' ';
                $decimal_point = ',';
                break;
            default:
                $thousands_sep = ',';
                $decimal_point = '.';
                break;
        }
        $indian_grouping = $output_format === 'indian';

        //if decimals are .00 remove them
        if (fmod($number, 1) === 0.00) {
            $decimals = 0;
        }

        // handle numbers with a lot of decimals like
        // 0.00035486302682 to bypass the decimals configured by the user
        // small floats are cast as "1.0E-5", use plain notation with
        // 15 significant digits so the decimals can be counted
        $plain = (string) $number;
        if (stripos($plain, 'e') !== false && (float) $number != 0) {
            $exponent = (int) floor(log10(abs((float) $number)));
            $plain = sprintf('%.' . max(0, 14 - $exponent) . 'F', (float) $number);
            $plain = rtrim(rtrim($plain, '0'), '.');
        }

        $data = explode('.', $plain);
        $decimals_in_number = count($data) > 1 ? end($data) : '';
        $total_decimals_in_number = strlen($decimals_in_number);
        $max_decimals = 8;

        // only for values below 1, 1.005 with 2 decimals is 1.00
        if (abs((float) $number) < 1 && str_starts_with($decimals_in_number, '0')) {
            preg_match('/^(0+)([1-9]\d*)/', $decimals_in_number, $matches);
            if (!empty($matches) && !empty($matches[1]) && !empty($matches[2])) {
                $leading_zeros = strlen($matches[1]);
                // keep a few significant digits on very small numbers
                $max_decimals = max($max_decimals, $leading_zeros + 4);

                if ($decimals >= 0 && strlen($matches[2]) > $decimals) {
                    $decimals = $leading_zeros + $decimals;
                } else {
                    $decimals = $leading_zeros + strlen($matches[2]);
                }
            }
        }

        if ($decimals == -1) {
            $decimals = $total_decimals_in_number;
        }

        $negation = ($number < 0) ? (-1) : 1;
        $coefficient = 10 ** $decimals;
        // (string) keeps only 14 significant digits, use 15 so values like
        // 999999999999999 are not rounded up while 0.29 * 100 stays 29
        $number = $negation * floor((float) sprintf('%.15g', abs($number) * $coefficient)) / $coefficient;

        if ($number > 1 && $decimals > $total_decimals_in_number) {
            $decimals = $total_decimals_in_number;
        }
        if ($decimals > $max_decimals) {
            $decimals = $max_decimals;
        }

        $formatted = number_format($number, $decimals, $decimal_point, $thousands_sep);

        // Floats only hold about 15 significant digits, 3e25 would be
        // shown as 30,000,000,000,000,000,570,425,344
        if (abs($number) >= 1e15) {
            $digits = sprintf('%.14e', abs($number));
            [$mantissa, $exponent] = explode('e', $digits);
            $integer = rtrim(str_replace('.', '', $mantissa), '0');
            $integer = str_pad($integer, (int) $exponent + 1, '0');
            $formatted = ($number < 0 ? '-' : '') . strrev(implode($thousands_sep, str_split(strrev($integer), 3)));
            if ($indian_grouping) {
                $grouped = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', substr($integer, 0, -3)) . ',' . substr($integer, -3);
                $formatted = ($number < 0 ? '-' : '') . $grouped;
            }
        }

        // Indian numbering groups by two after the first thousand: 12,34,567
        // (numbers from 1e15 are grouped above without float noise)
        if ($indian_grouping && abs($number) < 1e15) {
            $parts = explode('.', number_format($number, $decimals, '.', ''));
            $sign = str_starts_with($parts[0], '-') ? '-' : '';
            $int = ltrim($parts[0], '-');
            if (strlen($int) > 3) {
                $int = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', substr($int, 0, -3)) . ',' . substr($int, -3);
            }
            $formatted = $sign . $int . (isset($parts[1]) ? '.' . $parts[1] : '');
        }

        // When no decimals were requested show only the significant
        // ones, 3.5273962 instead of 3.52739620
        if ($requested_decimals == -1 && $decimals > 0) {
            $formatted = rtrim(rtrim($formatted, '0'), $decimal_point);
        }

        return $formatted;
    }
}
