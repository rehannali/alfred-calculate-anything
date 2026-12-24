<?php

namespace Workflow\Tools;

use DateTimeZone;
use Workflow\CalculateAnything as CalculateAnything;

class Color extends CalculateAnything implements CalculatorInterface
{
    private $query;
    private $lang;
    private $keywords;
    private $stop_words;

    /**
     * Construct
     */
    public function __construct($query)
    {
        $this->query = $query;
        $this->lang = $this->getTranslation('color');
        $this->keywords = $this->getKeywords('color');
        $this->stop_words = $this->getStopWords('color');
    }


    /**
     * shouldProcess
     *
     * @param integer $strlenght
     * @return bool
     */
    public function shouldProcess(int $strlenght = 0)
    {
        if ($strlenght >= 3) {
            return true;
        }
        return false;
    }


    /**
     * Process query
     * "#336699 rgb" converts to one format,
     * "#336699" shows the color in every format
     *
     * @return mixed
     */
    public function processQuery()
    {
        $query = trim(preg_replace('/\s+/', ' ', $this->query));
        if ($query === '') {
            return $this->output([]);
        }

        // Remove the stop words: "#336699 to rgb"
        $stop_words = $this->getStopWordsString($this->stop_words, ' %s ');
        $query = trim(preg_replace('/' . $stop_words . '/i', ' ', ' ' . $query . ' '));
        $query = preg_replace('!\s+!', ' ', $query);

        // The target format is the last word when it is a known format
        $target = '';
        $parts = explode(' ', $query);
        $last = strtolower(end($parts));
        if (count($parts) > 1 && in_array($last, array_keys($this->formats()), true)) {
            $target = $last;
            array_pop($parts);
        }

        $color = $this->parseColor(implode(' ', $parts));
        if (!$color) {
            return $this->output([]);
        }

        $formats = $target ? [$target] : array_diff(array_keys($this->formats()), ['hsb']);
        $values = [];
        foreach ($formats as $format) {
            $method = 'to' . strtoupper($this->formats()[$format]);
            $value = $this->$method(['from' => $color['type'], 'to' => $format, 'value' => $color['rgb']]);
            if (is_string($value) && $value !== '') {
                $values[$format] = $value;
            }
        }

        return $this->output($values);
    }


    /**
     * Formats that can be used as target
     * format => converter suffix
     *
     * @return array
     */
    private function formats()
    {
        return [
            'hex' => 'hex',
            'rgb' => 'rgb',
            'hsl' => 'hsl',
            'hsv' => 'hsv',
            'hsb' => 'hsv',
            'hwb' => 'hwb',
            'cmyk' => 'cmyk',
            'lab' => 'lab',
        ];
    }


    /**
     * Parse a color in any supported format
     * returns the type and normalized rgb channels
     *
     * @param string $value
     * @return array|false
     */
    private function parseColor($value)
    {
        $value = trim($value);
        $named = $this->namedColors();
        if (isset($named[strtolower($value)])) {
            $value = $named[strtolower($value)];
        }

        // hex without the hash: ff0000
        if (preg_match('/^([a-f0-9]{3}|[a-f0-9]{6}|[a-f0-9]{8})$/i', $value)) {
            $value = '#' . $value;
        }

        // rgba() and hsla() use the same parsers
        $value = preg_replace('/^(rgb|hsl)a\(/i', '$1(', $value);

        $type = $this->getColorType(strtolower($value));
        $method = 'from' . strtoupper($type);
        if (!$type || !is_callable([$this, $method])) {
            return false;
        }

        $rgb = $this->$method($value);
        if (!is_array($rgb) || !isset($rgb['red'], $rgb['green'], $rgb['blue'])) {
            return false;
        }
        foreach (['red', 'green', 'blue'] as $channel) {
            if (!is_numeric($rgb[$channel])) {
                return false;
            }
            $rgb[$channel] = (int) max(0, min(255, round((float) $rgb[$channel])));
        }

        $alpha = isset($rgb['alpha']) && $rgb['alpha'] !== '' ? (float) $rgb['alpha'] : '';
        $rgb['alpha'] = ($alpha === '' || $alpha >= 1) ? '' : max(0, $alpha);

        return ['type' => $type, 'rgb' => $rgb];
    }


    /**
     * CSS named colors
     *
     * @return array
     */
    private function namedColors()
    {
        return [
            'aliceblue' => '#f0f8ff', 'antiquewhite' => '#faebd7', 'aqua' => '#00ffff', 'aquamarine' => '#7fffd4',
            'azure' => '#f0ffff', 'beige' => '#f5f5dc', 'bisque' => '#ffe4c4', 'black' => '#000000',
            'blanchedalmond' => '#ffebcd', 'blue' => '#0000ff', 'blueviolet' => '#8a2be2', 'brown' => '#a52a2a',
            'burlywood' => '#deb887', 'cadetblue' => '#5f9ea0', 'chartreuse' => '#7fff00', 'chocolate' => '#d2691e',
            'coral' => '#ff7f50', 'cornflowerblue' => '#6495ed', 'cornsilk' => '#fff8dc', 'crimson' => '#dc143c',
            'cyan' => '#00ffff', 'darkblue' => '#00008b', 'darkcyan' => '#008b8b', 'darkgoldenrod' => '#b8860b',
            'darkgray' => '#a9a9a9', 'darkgreen' => '#006400', 'darkgrey' => '#a9a9a9', 'darkkhaki' => '#bdb76b',
            'darkmagenta' => '#8b008b', 'darkolivegreen' => '#556b2f', 'darkorange' => '#ff8c00', 'darkorchid' => '#9932cc',
            'darkred' => '#8b0000', 'darksalmon' => '#e9967a', 'darkseagreen' => '#8fbc8f', 'darkslateblue' => '#483d8b',
            'darkslategray' => '#2f4f4f', 'darkslategrey' => '#2f4f4f', 'darkturquoise' => '#00ced1', 'darkviolet' => '#9400d3',
            'deeppink' => '#ff1493', 'deepskyblue' => '#00bfff', 'dimgray' => '#696969', 'dimgrey' => '#696969',
            'dodgerblue' => '#1e90ff', 'firebrick' => '#b22222', 'floralwhite' => '#fffaf0', 'forestgreen' => '#228b22',
            'fuchsia' => '#ff00ff', 'gainsboro' => '#dcdcdc', 'ghostwhite' => '#f8f8ff', 'gold' => '#ffd700',
            'goldenrod' => '#daa520', 'gray' => '#808080', 'green' => '#008000', 'greenyellow' => '#adff2f',
            'grey' => '#808080', 'honeydew' => '#f0fff0', 'hotpink' => '#ff69b4', 'indianred' => '#cd5c5c',
            'indigo' => '#4b0082', 'ivory' => '#fffff0', 'khaki' => '#f0e68c', 'lavender' => '#e6e6fa',
            'lavenderblush' => '#fff0f5', 'lawngreen' => '#7cfc00', 'lemonchiffon' => '#fffacd', 'lightblue' => '#add8e6',
            'lightcoral' => '#f08080', 'lightcyan' => '#e0ffff', 'lightgoldenrodyellow' => '#fafad2', 'lightgray' => '#d3d3d3',
            'lightgreen' => '#90ee90', 'lightgrey' => '#d3d3d3', 'lightpink' => '#ffb6c1', 'lightsalmon' => '#ffa07a',
            'lightseagreen' => '#20b2aa', 'lightskyblue' => '#87cefa', 'lightslategray' => '#778899', 'lightslategrey' => '#778899',
            'lightsteelblue' => '#b0c4de', 'lightyellow' => '#ffffe0', 'lime' => '#00ff00', 'limegreen' => '#32cd32',
            'linen' => '#faf0e6', 'magenta' => '#ff00ff', 'maroon' => '#800000', 'mediumaquamarine' => '#66cdaa',
            'mediumblue' => '#0000cd', 'mediumorchid' => '#ba55d3', 'mediumpurple' => '#9370db', 'mediumseagreen' => '#3cb371',
            'mediumslateblue' => '#7b68ee', 'mediumspringgreen' => '#00fa9a', 'mediumturquoise' => '#48d1cc', 'mediumvioletred' => '#c71585',
            'midnightblue' => '#191970', 'mintcream' => '#f5fffa', 'mistyrose' => '#ffe4e1', 'moccasin' => '#ffe4b5',
            'navajowhite' => '#ffdead', 'navy' => '#000080', 'oldlace' => '#fdf5e6', 'olive' => '#808000',
            'olivedrab' => '#6b8e23', 'orange' => '#ffa500', 'orangered' => '#ff4500', 'orchid' => '#da70d6',
            'palegoldenrod' => '#eee8aa', 'palegreen' => '#98fb98', 'paleturquoise' => '#afeeee', 'palevioletred' => '#db7093',
            'papayawhip' => '#ffefd5', 'peachpuff' => '#ffdab9', 'peru' => '#cd853f', 'pink' => '#ffc0cb',
            'plum' => '#dda0dd', 'powderblue' => '#b0e0e6', 'purple' => '#800080', 'rebeccapurple' => '#663399',
            'red' => '#ff0000', 'rosybrown' => '#bc8f8f', 'royalblue' => '#4169e1', 'saddlebrown' => '#8b4513',
            'salmon' => '#fa8072', 'sandybrown' => '#f4a460', 'seagreen' => '#2e8b57', 'seashell' => '#fff5ee',
            'sienna' => '#a0522d', 'silver' => '#c0c0c0', 'skyblue' => '#87ceeb', 'slateblue' => '#6a5acd',
            'slategray' => '#708090', 'slategrey' => '#708090', 'snow' => '#fffafa', 'springgreen' => '#00ff7f',
            'steelblue' => '#4682b4', 'tan' => '#d2b48c', 'teal' => '#008080', 'thistle' => '#d8bfd8',
            'tomato' => '#ff6347', 'turquoise' => '#40e0d0', 'violet' => '#ee82ee', 'wheat' => '#f5deb3',
            'white' => '#ffffff', 'whitesmoke' => '#f5f5f5', 'yellow' => '#ffff00', 'yellowgreen' => '#9acd32',
        ];
    }


    /**
     * Detect the type of color from a string
     * @param $color_string
     *
     * @return string
     */
    public function getColorType($color_string)
    {
        $type = '';
        if(
            preg_match('/^#[a-f0-9]{3}$/i', $color_string) ||
            preg_match('/^#[a-f0-9]{6}$/i', $color_string) ||
            preg_match('/^#[a-f0-9]{8}$/i', $color_string)
        ) {
            $type = 'hex';
        } elseif (str_starts_with($color_string, 'rgba')) {
            $type = 'rgba';
        } elseif (str_starts_with($color_string, 'rgb')) {
            $type = 'rgb';
        } elseif (str_starts_with($color_string, 'hsl')) {
            $type = 'hsl';
        } elseif (str_starts_with($color_string, 'hwb')) {
            $type = 'hwb';
        } elseif (str_starts_with($color_string, 'cmyk')) {
            $type = 'cmyk';
        } elseif (str_starts_with($color_string, 'hsv')) {
            $type = 'hsv';
        } elseif (str_starts_with($color_string, 'hsb')) {
            $type = 'hsv';
        } elseif (str_starts_with($color_string, 'yuv')) {
            $type = 'yuv';
        } elseif (str_starts_with($color_string, 'xyz')) {
            $type = 'xyz';
        } elseif (str_contains($color_string, 'lab(')) {
            $type = 'lab';
        }

        return $type;
    }




    /**
     * Parse HEX color
     * @param $color
     *
     * @return array
     */
    public function fromHEX($color)
    {
        $color = str_replace('#', '', $color);
        $color = preg_replace("/[^0-9A-Fa-f]/", '', $color);
        $rgb = ['red' => 0, 'green' => 0, 'blue' => 0, 'alpha' => ''];
        $characters = strlen($color);

        if ($characters === 8) {
            $rgb['red'] = hexdec(substr($color, 0, 2));
            $rgb['green'] = hexdec(substr($color, 2, 2));
            $rgb['blue'] = hexdec(substr($color, 4, 2));
            $rgb['alpha'] = hexdec(substr($color, 6, 2)) / 255;
        } elseif ($characters === 6) {
            $rgb['red'] = hexdec(substr($color, 0, 2));
            $rgb['green'] = hexdec(substr($color, 2, 2));
            $rgb['blue'] = hexdec(substr($color, 4, 2));
        } elseif ($characters === 3) {
            $rgb['red'] = hexdec(str_repeat(substr($color, 0, 1), 2));
            $rgb['green'] = hexdec(str_repeat(substr($color, 1, 1), 2));
            $rgb['blue'] = hexdec(str_repeat(substr($color, 2, 1), 2));
        }

        return $rgb;
    }


    /**
     * Parse RGB
     * @param $color
     *
     * @return array
     */
    public function fromRGB($color)
    {
        $rgb = ['red' => 0, 'green' => 0, 'blue' => 0, 'alpha' => ''];
        $matches = null;
        $color = str_replace(';', '', $color);

        // matches rgb(170, 161, 35, 0.85)
        preg_match('/rgb\( *(\d{1,3} *, *\d{1,3} *, *\d{1,3} *, *[0-1]*(\.\d{1,})?) *\)/i', $color, $matches);
        if(!empty($matches) && isset($matches[1])){
            $channels = explode(',', $matches[1]);
            $mapped = array_map('trim', $channels);
            $rgb['red'] = $mapped[0];
            $rgb['green'] = $mapped[1];
            $rgb['blue'] = $mapped[2];
            $rgb['alpha'] = $mapped[3];

            return $rgb;
        }

        // matches rgb(52 48 48 / 83%)
        preg_match('/rgb\( *(\d{1,3} * *\d{1,3} * *\d{1,3} * *\/ * *(\d+)%) *\)/i', $color, $matches);
        if (!empty($matches) && isset($matches[1])) {
            $start = explode('/', $matches[1]);
            $channels = explode(' ', trim($start[0]));
            $mapped = array_map('trim', $channels);

            $rgb['red'] = $mapped[0];
            $rgb['green'] = $mapped[1];
            $rgb['blue'] = $mapped[2];
            $rgb['alpha'] = $matches[2] / 100;

            return $rgb;
        }

        // matches rgb(170 161 35)
        preg_match('/rgb\( *(\d{1,3} * *\d{1,3} * *\d{1,3}) *\)/i', $color, $matches);
        if (!empty($matches) && isset($matches[1])) {
            $channels = explode(' ', $matches[1]);
            $mapped = array_map('trim', $channels);

            $rgb['red'] = $mapped[0];
            $rgb['green'] = $mapped[1];
            $rgb['blue'] = $mapped[2];

            return $rgb;
        }

        // matches rgb(170, 161, 35)
        preg_match('/rgb\( *(\d{1,3} *, *\d{1,3} *, *\d{1,3}) *\)/i', $color, $matches);
        $channels = explode(',', $matches[1]);
        $mapped = array_map('trim', $channels);

        $rgb['red'] = $mapped[0];
        $rgb['green'] = $mapped[1];
        $rgb['blue'] = $mapped[2];

        return $rgb;
    }


    /**
     * Parse HSL
     * @param $color
     *
     * @return array
     */
    public function fromHSL($color)
    {
        $rgb = ['red' => 0, 'green' => 0, 'blue' => 0, 'alpha' => ''];
        $alpha = '';
        $hue = 0;
        $lightness = 0;
        $saturation = 0;

        if (is_string($color)) {
            $matches = null;
            preg_match('/hsl\( *(-?\d{1,3}(?:\.\d+)?) *[, ] *(\d{1,3}(?:\.\d+)?)%? *[, ] *(\d{1,3}(?:\.\d+)?)%? *(?:[,\/] *(\d*\.?\d+)(%?))? *\)/i', $color, $matches);

            if (empty($matches)) {
                return [];
            }

            $alpha = '';
            if (isset($matches[4]) && $matches[4] !== '') {
                $alpha = !empty($matches[5]) ? $matches[4] / 100 : (float) $matches[4];
            }

            $hue = $matches[1];
            $saturation = $matches[2];
            $lightness = $matches[3];
        }

        if (is_array($color)) {
            $hue = $color['hue'];
            $saturation = $color['saturation'];
            $lightness = $color['lightness'];
        }

        $h = (360 + (intval($hue) % 360)) % 360;  // hue values can be less than 0 and greater than 360. This normalises them into the range 0-360.
        $c = (1 - abs(2 * ($lightness / 100) - 1)) * ($saturation / 100);
        $x = $c * (1 - abs(fmod($h / 60, 2) - 1));
        $m = ($lightness / 100) - ($c / 2);


        if ($h >= 0 && $h <= 60) {
            $rgb = [
                'red' => ($c + $m) * 255,
                'green' => ($x + $m) * 255,
                'blue' => $m * 255
            ];
        }

        if ($h > 60 && $h <= 120) {
            $rgb = [
                'red' => ($x + $m) * 255,
                'green' => ($c + $m) * 255,
                'blue' => $m * 255
            ];
        }

        if ($h > 120 && $h <= 180) {
            $rgb = [
                'red' => $m * 255,
                'green' => ($c + $m) * 255,
                'blue' => ($x + $m) * 255
            ];
        }

        if ($h > 180 && $h <= 240) {
            $rgb = [
                'red' => $m * 255,
                'green' => ($x + $m) * 255,
                'blue' => ($c + $m) * 255
            ];
        }

        if ($h > 240 && $h <= 300) {
            $rgb = [
                'red' => ($x + $m) * 255,
                'green' => $m * 255,
                'blue' => ($c + $m) * 255
            ];
        }

        if ($h > 300 && $h <= 360) {
            $rgb = [
                'red' => ($c + $m) * 255,
                'green' => $m * 255,
                'blue' => ($x + $m) * 255
            ];
        }

        $rgb['alpha'] = $alpha;

        return $rgb;
    }



    /**
     * Parse HWB
     * @param $color
     *
     * @return array
     */
    public function fromHWB($color)
    {
        $matches = null;
        preg_match('/hwb\( *(-?\d{1,3}) *, *(\d{1,3}%) *, *(\d{1,3}%) *\)/i', $color, $matches);
        if (empty($matches)) {
            preg_match('/hwb\( *(-?\d{1,3}) *, *(\d{1,3})%? *, *(\d{1,3})%? *\)/i', $color, $matches);
        }

        if (empty($matches)) {
            return [];
        }
        $h = intval($matches[1]);
        $w = $matches[2];
        $b = $matches[3];
        if (str_contains($w, '%')) {
            $w = str_replace('%', '', $w);
            $w = $w / 100;
        }
        if (str_contains($b, '%')) {
            $b = str_replace('%', '', $b);
            $b = $b / 100;
        }

        $rgb = [];
        $rgbArr = [];
        $rgbFromHLS = $this->hslToRgb($h, 1, 0.50);

        $rgbArr[] = $rgbFromHLS['red'] / 255;
        $rgbArr[] = $rgbFromHLS['green'] / 255;
        $rgbArr[] = $rgbFromHLS['blue'] / 255;

        $tot = $w + $b;
        if ($tot > 1) {
            $w = round($w / $tot, 2);
            $b = round($b / $tot, 2);
        }

        $rgbArr = array_map(function ($v) use ($b, $w) {
            $v *= (1 - ($w) - ($b));
            $v += $w;
            $v *= 255;

            /*if (is_numeric($v) && floor($v) != $v) {
                print_r("$v is decimal - ");
            }*/
            return round($v);
        }, $rgbArr);

        $rgb['red'] = $rgbArr[0];
        $rgb['green'] = $rgbArr[1];
        $rgb['blue'] = $rgbArr[2];

        return $rgb;
    }



    /**
     * Parse lab
     * @param $color
     *
     * @return array
     */
    public function fromLAB($color)
    {
        $matches = [];
        $separator = ',';
        preg_match('/cielab\( *(\d{1,3}\.?\d*%? *, *-?\d{1,3}\.?\d* *, *-?\d{1,3}\.?\d*) *\)/i', $color, $matches);

        if (empty($matches)) {
            preg_match('/lab\( *(\d{1,3}\.?\d*%? *, *-?\d{1,3}\.?\d* *, *-?\d{1,3}\.?\d*) *\)/i', $color, $matches);
        }

        if (empty($matches)) {
            preg_match('/lab\( *(\d{1,3}\.?\d*%? * *-?\d{1,3}\.?\d* * *-?\d{1,3}\.?\d*) *\)/i', $color, $matches);

            if (!empty($matches) && isset($matches[1])) {
                $separator = ' ';
            }
        }

        $channels = explode($separator, $matches[1]);
        $mapped = array_map('trim', $channels);
        $l = str_replace('%', '', $mapped[0]);
        $a = $mapped[1];
        $b = $mapped[2];

        $y = ($l + 16) / 116;
        $x = $a / 500 + $y;
        $z = $y - $b / 200;

        if (pow($y, 3) > 0.008856) {
            $y = pow($y, 3);
        } else {
            $y = ($y - 16 / 116) / 7.787;
        }

        if (pow($x, 3) > 0.008856) {
            $x = pow($x, 3);
        } else {
            $x = ($x - 16 / 116) / 7.787;
        }

        if (pow($z, 3) > 0.008856) {
            $z = pow($z, 3);
        } else {
            $z = ($z - 16 / 116) / 7.787;
        }

        $x = round(95.047 * $x, 4);
        $y = round(100.000 * $y, 4);
        $z = round(108.883 * $z, 4);

        if ($x > 95.047) {
            $x = 95.047;
        }
        if ($y > 100) {
            $y = 100;
        }
        if ($z > 108.883) {
            $z = 108.883;
        }

        $x = $x / 100;
        $y = $y / 100;
        $z = $z / 100;

        $r = $x * 3.2406 + $y * -1.5372 + $z * -0.4986;
        $g = $x * -0.9689 + $y * 1.8758 + $z * 0.0415;
        $b = $x * 0.0557 + $y * -0.2040 + $z * 1.0570;

        if ($r > 0.0031308) {
            $r = 1.055 * pow($r, (1 / 2.4)) - 0.055;
        } else {
            $r = 12.92 * $r;
        }

        if ($g > 0.0031308) {
            $g = 1.055 * pow($g, (1 / 2.4)) - 0.055;
        } else {
            $g = 12.92 * $g;
        }

        if ($b > 0.0031308) {
            $b = 1.055 * pow($b, (1 / 2.4)) - 0.055;
        } else {
            $b = 12.92 * $b;
        }

        $rgb = ['red' => 0, 'green' => 0, 'blue' => 0, 'alpha' => ''];
        $rgb['red'] = intval(max(0, min(255, $r * 255)));
        $rgb['green'] = intval(max(0, min(255, $g * 255)));
        $rgb['blue'] = intval(max(0, min(255, $b * 255)));

        return $rgb;
    }



    /**
     * Parse YUB
     * @param $color
     * TODO: parse YUB from string
     *
     * @return array
     */
    public function fromYUB_($color)
    {
        $rgb = ['red' => 0, 'green' => 0, 'blue' => 0, 'alpha' => ''];
        $y = intval($input[0], 10);
        $u = intval($input[1], 10) / 255 * 222 - 111;
        $v = intval($input[2], 10) / 255 * 312 - 155;

        $rgb['red'] = round($y + $v / 0.877);
        $rgb['green'] = round($y - 0.39466 * $u - 0.5806 * $v);
        $rgb['blue'] = round($y + $u / 0.493);

        return $rgb;
    }


    /**
     * To HEX
     * @param $colorData
     *
     * @return string
     */
    public function toHEX($colorData)
    {
        $color = $colorData['value'];

        // dechex(0) is "0", every channel needs two digits
        $hex = sprintf('#%02x%02x%02x', $color['red'], $color['green'], $color['blue']);

        if ($color['alpha'] !== '') {
            $hex .= sprintf('%02x', (int) round((float) $color['alpha'] * 255));
        }

        return $hex;
    }


    /**
     * To RGB
     * @param $colorData
     *
     * @return string
     */
    public function toRGB($colorData)
    {
        $color = $colorData['value'];
        $r = $color['red'];
        $g = $color['green'];
        $b = $color['blue'];

        if ($color['alpha'] === '') {
            return 'rgb(' . $r . ', ' . $g . ', ' . $b . ')';
        }

        $a = $color['alpha'];

        return 'rgba(' . $r . ', ' . $g . ', ' . $b . ', ' . round($a, 2 ) .')';
    }


    /**
     * To HSL
     * @param $colorData
     *
     * @return string
     */
    public function toHSL($colorData) {
        $hsl = [];
        $color = $colorData['value'];
        $r = $color['red'];
        $g = $color['green'];
        $b = $color['blue'];

        $r /= 255;
        $g /= 255;
        $b /= 255;

        $max = max($r, $g, $b);
        $min = min($r, $g, $b);

        $h = 0;
        $s = 0;
        $l = ( $max + $min ) / 2;
        $d = $max - $min;

        if( $d === 0 ){
            $h = $s = 0; // achromatic
        } else {
            $s = $d / ( 1 - abs( 2 * $l - 1 ) );

            switch( $max ){
                case $r:
                    $h = 60 * fmod( ( ( $g - $b ) / $d ), 6 );
                    if ($b > $g) {
                        $h += 360;
                    }
                    break;

                case $g:
                    $h = 60 * ( ( $b - $r ) / $d + 2 );
                    break;

                case $b:
                    $h = 60 * ( ( $r - $g ) / $d + 4 );
                    break;
            }
        }

        $hsl['h'] = round($h);
        $hsl['s'] = round($s, 2 ) * 100;
        $hsl['l'] = round($l, 2 ) * 100;

        return 'hsl(' . $hsl['h'] . ', ' . $hsl['s'] . '%, ' . $hsl['l'] . '%)';
    }



    /**
     * To HWB
     * @param $colorData
     *
     * @return string
     */
    public function toHWB($colorData) {
        $hwb = [];
        $color = $colorData['value'];
        $r = $color['red'];
        $g = $color['green'];
        $b = $color['blue'];

        $r /= 255;
        $g /= 255;
        $b /= 255;

        $h = 0;
        $max = max($r, $g, $b);
        $min = min($r, $g, $b);
        $d = $max - $min;
        $w = min($r, $g, $b);
        $v = max($r, $g, $b);
        $black = 1 - $v;

        if( $d === 0 ){
            $h = 0;
        } else {
            switch( $max ){
                case $r:
                    $h = 60 * fmod(( ( $g - $b ) / $d ), 6 );
                    if ($b > $g) {
                        $h += 360;
                    }
                    break;

                case $g:
                    $h = 60 * ( ( $b - $r ) / $d + 2 );
                    break;

                case $b:
                    $h = 60 * ( ( $r - $g ) / $d + 4 );
                    break;
            }
        }

        $hwb['h'] = round($h, 0 );
        $hwb['w'] = round($w, 2 ) * 100;
        $hwb['b'] = round($black, 2 ) * 100;

        return 'hwb(' . $hwb['h'] . ', ' . $hwb['w'] . '%, ' . $hwb['b'] . '%)';
    }




    public function toHSV($colorData)
    {
        $hsv = [];
        $color = $colorData['value'];
        $r = $color['red'];
        $g = $color['green'];
        $b = $color['blue'];

        $r /= 255;
        $g /= 255;
        $b /= 255;

        $max = max($r, $g, $b);
        $min = min($r, $g, $b);
        $h = 0;
        $d = $max - $min;
        $v = $max;

        if ($d === 0) {
            $h = $s = 0; // achromatic
        } else {
            $s = $d / $max;

            switch( $max ){
                case $r:
                    $h = 60 * fmod( ( ( $g - $b ) / $d ), 6 );
                    if ($b > $g) {
                        $h += 360;
                    }
                    break;

                case $g:
                    $h = 60 * ( ( $b - $r ) / $d + 2 );
                    break;

                case $b:
                    $h = 60 * ( ( $r - $g ) / $d + 4 );
                    break;
            }
        }

        $hsv['h'] = round($h, 0 );
        $hsv['s'] = round($s, 2 ) * 100;
        $hsv['v'] = round($v, 2 ) * 100;

        return 'hsv(' . $hsv['h'] . ', ' . $hsv['s'] . '%, ' . $hsv['v'] . '%)';
    }


    /**
     * To CMYK
     * @param $colorData
     *
     * @return string
     */
    public function toCMYK($colorData)
    {
        $color = $colorData['value'];
        $r = $color['red'];
        $g = $color['green'];
        $b = $color['blue'];

        $cyan = 255 - $r;
        $magenta = 255 - $g;
        $yellow = 255 - $b;
        $black = min($cyan, $magenta, $yellow);
        $cyan = @(($cyan - $black) / (255 - $black)) * 255;
        $magenta = @(($magenta - $black) / (255 - $black)) * 255;
        $yellow = @(($yellow - $black) / (255 - $black)) * 255;

        $cmyk = [
            'c' => round($cyan / 255, 2 ) * 100,
            'm' => round($magenta / 255, 2 ) * 100,
            'y' => round($yellow / 255, 2 ) * 100,
            'k' => round($black / 255, 2 ) * 100
        ];

        return 'cmyk(' . $cmyk['c'] . '%, ' . $cmyk['m'] . '%, ' . $cmyk['y'] . '%, ' . $cmyk['k'] . '%)';
    }


    /**
     * To YUV
     * @param $colorData
     *
     * @return string
     */
    public function toYUV($colorData)
    {
        $yuv = [];
        $color = $colorData['value'];

        $r = intval($color['red'], 10);
        $g = intval($color['green'], 10);
        $b = intval($color['blue'], 10);

        $y = round(0.299 * $r + 0.587 * $g + 0.114 * $b);
        $u = round(((($b - $y) * 0.493) + 111) / 222 * 255);
        $v = round(((($r - $y) * 0.877) + 155) / 312 * 255);

        $yuv['y'] = $y;
        $yuv['u'] = $u;
        $yuv['v'] = $v;

        return 'yuv(' . $yuv['y'] . ', ' . $yuv['u'] . ', ' . $yuv['v'] . ')';
    }



    /**
     * To XYZ
     * TODO: // check later when browser support is added
     *
     * @param $colorData
     *
     * @return string|array
     */
    public function toXYZ($colorData, $returnArray = false)
    {
        $xyz = [];
        $color = $colorData['value'];

        $r = $color['red'] / 255;
        $g = $color['green'] / 255;
        $b = $color['blue'] / 255;

        if ($r > 0.04045) {
            $r = pow((($r + 0.055) / 1.055), 2.4);
        } else {
            $r /= 12.92;
        }

        if ($g > 0.04045) {
            $g = pow((($g + 0.055) / 1.055), 2.4);
        } else {
            $g /= 12.92;
        }

        if ($b > 0.04045) {
            $b = pow((($b + 0.055) / 1.055), 2.4);
        } else {
            $b = $b / 12.92;
        }

        $r *= 100;
        $g *= 100;
        $b *= 100;

        $x = round($r * 0.4124 + $g * 0.3576 + $b * 0.1805, 4);
        $y = round($r * 0.2126 + $g * 0.7152 + $b * 0.0722, 4);
        $z = round($r * 0.0193 + $g * 0.1192 + $b * 0.9505, 4);

        if ($x > 95.047) {
            $x = 95.047;
        }
        if ($y > 100) {
            $y = 100;
        }
        if ($z > 108.883) {
            $z = 108.883;
        }

        if ($returnArray) {
            return [
                'x' => $x,
                'y' => $y,
                'z' => $z,
            ];
        }
        return 'color(xyz ' . $x . ' ' . $y . ' ' . $z . ')';
    }


    /**
     * To Ciec Lab
     * @param $colorData
     *
     * @return string
     */
    public function toLAB($colorData)
    {
        $xyz = $this->toXYZ($colorData, true);
        $x = $xyz['x'] / 95.047;
        $y = $xyz['y'] / 100.000;
        $z = $xyz['z'] / 108.883;

        if ($x > 0.008856) {
            $x = pow($x, 1 / 3);
        } else {
            $x = (7.787 * $x) + (16 / 116);
        }

        if ($y > 0.008856) {
            $y = pow($y, 1 / 3);
        } else {
            $y = (7.787 * $y) + (16 / 116);
        }

        if ($y > 0.008856) {
            $l = (116 * $y) - 16;
        } else {
            $l = 903.3 * $y;
        }

        if ($z > 0.008856) {
            $z = pow($z, 1 / 3);
        } else {
            $z = (7.787 * $z) + (16 / 116);
        }

        $l = round($l, 2);
        $a = round(500 * ($x - $y), 2);
        $b = round(200 * ($y - $z), 2);

        return 'lab(' . $l . '% ' . $a . ' ' . $b . ')';
    }


    public function hue2rgb($t1, $t2, $hue)
    {
        if ($hue < 0) $hue += 6;
        if ($hue >= 6) $hue -= 6;
        if ($hue < 1) return ($t2 - $t1) * $hue + $t1;
        else if($hue < 3) return $t2;
        else if($hue < 4) return ($t2 - $t1) * (4 - $hue) + $t1;
        else return $t1;

        return false;
    }


    function hslToRgb($hue, $sat, $light) {
        $t1 = 0;
        $t2 = 0;
        $r = 0;
        $g = 0;
        $b = 0;
        $hue /= 60;

        if ($light <= 0.5) {
            $t2 = $light * ($sat + 1);
        } else {
            $t2 = $light + $sat - ($light * $sat);
        }

        $t1 = $light * 2 - $t2;
        $r = $this->hue2rgb($t1, $t2, $hue + 2) * 255;
        $g = $this->hue2rgb($t1, $t2, $hue) * 255;
        $b = $this->hue2rgb($t1, $t2, $hue - 2) * 255;

        return [
            'red' => $r,
            'green' => $g,
            'blue' => $b,
        ];
}


    /**
     * Output
     * build the output the way
     * it should be displayed by Alfred
     *
     * @param array $result
     * @return array
     */
    public function output($values)
    {
        $strings = $this->lang;
        $items = [];

        if (empty($values)) {
            $items[] = [
                'title' => '...',
                'subtitle' => $strings['notvalid_subtitle'],
                'valid' => false,
            ];
            return $items;
        }

        foreach ($values as $format => $value) {
            $items[] = [
                'title' => $value,
                'subtitle' => is_string($format) ? sprintf($strings['format_subtitle'], strtoupper($format)) : '',
                'arg' => $value,
                'valid' => true,
            ];
        }

        return $items;
    }
}
