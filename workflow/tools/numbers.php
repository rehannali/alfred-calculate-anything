<?php

namespace Workflow\Tools;

use Workflow\CalculateAnything as CalculateAnything;

/**
 * Numbers
 *
 * Number bases:
 * 255 to hex, 255 bin, 0xff to dec, 0b1010 octal, 0o17
 *
 * Number scales, international and Indian:
 * 2.5 crore, 15 lakh to million, 1500000 in lakh, 3 billion to crore
 */
class Numbers extends CalculateAnything implements CalculatorInterface
{
    private $query;
    private $lang;
    private $stop_words;
    private $parsed;

    public function __construct($query)
    {
        $this->query = trim($query);
        $this->lang = $this->getTranslation('numbers');
        $this->stop_words = $this->getStopWords('units');
    }


    /**
     * Number bases, word => base
     *
     * @return array
     */
    private function bases()
    {
        return [
            'hex' => 16, 'hexadecimal' => 16,
            'dec' => 10, 'decimal' => 10,
            'oct' => 8, 'octal' => 8,
            'bin' => 2, 'binary' => 2,
        ];
    }


    /**
     * Number scales, word => value
     *
     * @return array
     */
    private function scales()
    {
        return [
            'k' => 1e3, 'thousand' => 1e3, 'thousands' => 1e3,
            'mn' => 1e6, 'million' => 1e6, 'millions' => 1e6,
            'bn' => 1e9, 'billion' => 1e9, 'billions' => 1e9,
            'tn' => 1e12, 'trillion' => 1e12, 'trillions' => 1e12,
            'lakh' => 1e5, 'lakhs' => 1e5, 'lac' => 1e5, 'lacs' => 1e5,
            'crore' => 1e7, 'crores' => 1e7, 'cr' => 1e7,
            // spanish and swedish
            'millon' => 1e6, 'millón' => 1e6, 'millones' => 1e6,
            'miljon' => 1e6, 'miljoner' => 1e6, 'miljard' => 1e9, 'miljarder' => 1e9,
        ];
    }


    /**
     * Name used in the results for a scale word
     *
     * @param string $word
     * @return string
     */
    private function scaleName($word)
    {
        $names = [
            'k' => 'thousand', 'thousands' => 'thousand', 'mn' => 'million', 'millions' => 'million',
            'bn' => 'billion', 'billions' => 'billion', 'tn' => 'trillion', 'trillions' => 'trillion',
            'lakhs' => 'lakh', 'lac' => 'lakh', 'lacs' => 'lakh', 'crores' => 'crore', 'cr' => 'crore',
            'millon' => 'million', 'millón' => 'million', 'millones' => 'million',
            'miljon' => 'million', 'miljoner' => 'million', 'miljard' => 'billion', 'miljarder' => 'billion',
        ];
        $word = isset($names[$word]) ? $names[$word] : $word;
        return isset($this->lang[$word]) ? $this->lang[$word] : $word;
    }


    public function shouldProcess(int $strlenght = 0)
    {
        $this->parsed = $this->parse($this->query);
        return !empty($this->parsed);
    }


    /**
     * Parse the query
     *
     * @param string $query
     * @return array|false
     */
    private function parse($query)
    {
        $query = mb_strtolower(preg_replace('/\s+/', ' ', $query), 'UTF-8');
        // non capturing, getStopWordsString() returns a capture group
        $stop = '(?:' . implode('|', array_map(function ($word) {
            return preg_quote($word, '/');
        }, $this->stop_words)) . ')';
        $bases = implode('|', array_keys($this->bases()));
        $scales = implode('|', array_keys($this->scales()));

        // A plain number: 1234567 or 12,34,567, shown in Indian and
        // international grouping. Only from 1,00,000 where both differ,
        // when the Indian format is selected or the input uses it
        $comma_decimals = $this->getSetting('decimal_separator', 'dot') === 'comma';
        if (preg_match('/^\d{1,3}(?:,?\d{2,3})*(?:\.\d+)?$/', $query) && !($comma_decimals && preg_match('/[.,]/', $query))) {
            $indian_input = (bool) preg_match('/^\d{1,2}(?:,\d{2})+,\d{3}(?:\.\d+)?$/', $query);
            $indian_output = $this->getSetting('number_output_format', 'comma_dot') === 'indian';
            $digits = str_replace(',', '', $query);
            if ((float) $digits >= 1e5 && ($indian_input || $indian_output)) {
                return ['type' => 'plain', 'value' => $digits];
            }
            return false;
        }

        // 0xff, 0b1010, 0o17 with an optional target base
        if (preg_match('/^(0x[0-9a-f]+|0b[01]+|0o[0-7]+)(?: (?:' . $stop . ' )?(' . $bases . '))?$/', $query, $m)) {
            return ['type' => 'base', 'value' => $m[1], 'to' => isset($m[2]) ? $m[2] : ''];
        }

        // 255 to hex
        if (preg_match('/^(\d+) ?(?:' . $stop . ' )?(' . $bases . ')$/', $query, $m)) {
            return ['type' => 'base', 'value' => $m[1], 'to' => $m[2]];
        }

        // 2.5 crore, 15 lakh to million, 1500000 in lakh
        if (preg_match('/^(\d[\d.,]*) ?(' . $scales . ')?(?: (?:' . $stop . ' )?(' . $scales . '))?$/u', $query, $m)) {
            $from = isset($m[2]) ? $m[2] : '';
            $to = isset($m[3]) ? $m[3] : '';
            if ($from === '' && $to === '') {
                return false;
            }
            return ['type' => 'scale', 'amount' => $m[1], 'from' => $from, 'to' => $to];
        }

        return false;
    }


    public function processQuery()
    {
        if (empty($this->parsed) && !$this->shouldProcess()) {
            return false;
        }

        if ($this->parsed['type'] === 'plain') {
            return $this->output($this->convertPlain($this->parsed['value']));
        }

        if ($this->parsed['type'] === 'base') {
            return $this->output($this->convertBase($this->parsed['value'], $this->parsed['to']));
        }

        return $this->output($this->convertScale($this->parsed));
    }


    /**
     * Plain number in both numbering systems
     * 1234567 = 12,34,567 = 1,234,567 = 12.35 lakh = 1.23 million
     *
     * @param string $digits
     * @return array
     */
    private function convertPlain($digits)
    {
        $parts = explode('.', $digits);
        $integer = ltrim($parts[0], '0') ?: '0';
        $fraction = isset($parts[1]) ? '.' . $parts[1] : '';

        $international = preg_replace('/\B(?=(\d{3})+(?!\d))/', ',', $integer) . $fraction;
        $indian = strlen($integer) > 3
            ? preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', substr($integer, 0, -3)) . ',' . substr($integer, -3) . $fraction
            : $integer . $fraction;

        $plain = $integer . $fraction;
        $results = [
            ['title' => $indian, 'value' => $plain, 'subtitle' => $this->lang['indian']],
            ['title' => $international, 'value' => $plain, 'subtitle' => $this->lang['international']],
        ];

        $number = (float) $digits;
        $scales = $this->scales();
        foreach ([['crore', 'lakh'], ['trillion', 'billion', 'million']] as $system) {
            foreach ($system as $scale) {
                if ($number >= $scales[$scale]) {
                    $results[] = $this->scaleResult($number, $scale);
                    break;
                }
            }
        }

        return $results;
    }


    /**
     * Convert between number bases
     *
     * @param string $value
     * @param string $to
     * @return array
     */
    private function convertBase($value, $to)
    {
        $prefixes = ['0x' => 16, '0b' => 2, '0o' => 8];
        $prefix = substr($value, 0, 2);
        $from = isset($prefixes[$prefix]) ? $prefixes[$prefix] : 10;
        $digits = $from === 10 ? $value : substr($value, 2);

        // stay within integers PHP can represent exactly
        $max = ['16' => 15, '10' => 18, '8' => 21, '2' => 63];
        if (strlen(ltrim($digits, '0')) > $max[(string) $from]) {
            return [['title' => $this->lang['too_large'], 'value' => '']];
        }
        $decimal = intval($digits, $from);

        $targets = $to ? [$this->bases()[$to]] : array_values(array_diff([10, 16, 8, 2], [$from]));
        $results = [];
        foreach ($targets as $base) {
            $converted = base_convert((string) $decimal, 10, $base);
            $display = ['16' => '0x', '8' => '0o', '2' => '0b', '10' => ''][(string) $base] . $converted;
            $results[] = [
                'title' => $base === 10 ? $this->formatNumber($decimal, 0) : $display,
                'value' => $converted,
                'subtitle' => $this->lang['base_' . $base],
            ];
        }

        return $results;
    }


    /**
     * Convert between number scales
     *
     * @param array $data
     * @return array
     */
    private function convertScale($data)
    {
        $scales = $this->scales();
        $number = $this->cleanupNumber($data['amount']);
        if ($data['from'] !== '') {
            $number = $number * $scales[$data['from']];
        }

        $results = [];
        if ($data['to'] !== '') {
            $results[] = $this->scaleResult($number, $data['to']);
            return $results;
        }

        // no target: the plain number, then the closest international and Indian scale
        $plain = $this->formatNumber($number, -1);
        $results[] = ['title' => $plain, 'value' => $this->unformatNumber($plain), 'subtitle' => $this->lang['number']];

        foreach ([['trillion', 'billion', 'million', 'thousand'], ['crore', 'lakh']] as $system) {
            foreach ($system as $scale) {
                if ($number >= $scales[$scale] && $scale !== $data['from']) {
                    $results[] = $this->scaleResult($number, $scale);
                    break;
                }
            }
        }

        return $results;
    }


    private function scaleResult($number, $scale)
    {
        $value = $this->formatNumber($number / $this->scales()[$scale], -1);
        return [
            'title' => $value . ' ' . $this->scaleName($scale),
            'value' => $this->unformatNumber($value),
            'subtitle' => $this->getText('action_copy'),
        ];
    }


    public function output($results)
    {
        $items = [];
        foreach ($results as $result) {
            $items[] = [
                'title' => $result['title'],
                'subtitle' => isset($result['subtitle']) ? $result['subtitle'] : '',
                'arg' => $result['title'],
                'valid' => $result['value'] !== '',
                'mods' => [
                    'cmd' => [
                        'valid' => $result['value'] !== '',
                        'arg' => $result['value'],
                        'subtitle' => $this->lang['cmd'],
                    ],
                ],
            ];
        }

        return $items;
    }
}
