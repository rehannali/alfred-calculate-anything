<?php

namespace Workflow\Tools;

use Workflow\CalculateAnything as CalculateAnything;

/**
 * Scientific
 *
 * Evaluates math expressions with functions without eval():
 * sin 30, cos(pi rad), sqrt 16, log2(1024), 2^10, 5!, 2pi, pow(2, 8)
 */
class Scientific extends CalculateAnything implements CalculatorInterface
{
    private $query;
    private $lang;
    private $tokens = [];
    private $pos = 0;
    private $degrees = true;
    private $uses_trig = false;
    private $error = '';

    public function __construct($query)
    {
        $this->query = trim($query);
        $this->lang = $this->getTranslation('scientific');
    }


    /**
     * Functions: name => [minimum arguments, maximum arguments]
     *
     * @return array
     */
    public static function functions()
    {
        return [
            'sin' => [1, 1], 'cos' => [1, 1], 'tan' => [1, 1],
            'asin' => [1, 1], 'acos' => [1, 1], 'atan' => [1, 1],
            'sinh' => [1, 1], 'cosh' => [1, 1], 'tanh' => [1, 1],
            'asinh' => [1, 1], 'acosh' => [1, 1], 'atanh' => [1, 1],
            'log' => [1, 2], 'log2' => [1, 1], 'log10' => [1, 1], 'ln' => [1, 1], 'exp' => [1, 1],
            'sqrt' => [1, 1], 'cbrt' => [1, 1], 'root' => [2, 2], 'pow' => [2, 2],
            'abs' => [1, 1], 'ceil' => [1, 1], 'floor' => [1, 1], 'round' => [1, 1], 'trunc' => [1, 1],
            'rint' => [1, 1], 'near' => [1, 1], 'sign' => [1, 1],
            'dtor' => [1, 1], 'rtod' => [1, 1], 'min' => [1, 20], 'max' => [1, 20],
        ];
    }


    private static function constants()
    {
        return ['pi' => M_PI, 'π' => M_PI, 'tau' => 2 * M_PI, 'e' => M_E];
    }


    /**
     * Only handle real expressions, plain arithmetic like 100 * 2 is
     * left to Alfred's calculator
     */
    public function shouldProcess(int $strlenght = 0)
    {
        if (!$this->tokenize($this->prepare($this->query))) {
            return false;
        }

        foreach ($this->tokens as $token) {
            if (in_array($token[0], ['func', 'const'], true) || in_array($token[1], ['^', '!'], true)) {
                return true;
            }
        }

        return false;
    }


    /**
     * Remove angle units and choose degrees or radians
     *
     * @param string $query
     * @return string
     */
    private function prepare($query)
    {
        $query = mb_strtolower($query, 'UTF-8');
        $this->degrees = $this->getSetting('angle_unit', 'degrees') !== 'radians';

        if (preg_match('/(°|\bdeg(rees?)?\b)/u', $query)) {
            $this->degrees = true;
        } elseif (preg_match('/\brad(ians?)?\b/u', $query)) {
            $this->degrees = false;
        }

        return trim(preg_replace('/(°|\bdeg(rees?)?\b|\brad(ians?)?\b)/u', ' ', $query));
    }


    /**
     * Split the expression into tokens
     *
     * @param string $expression
     * @return bool false when it contains anything unknown
     */
    private function tokenize($expression)
    {
        $comma_decimals = $this->getSetting('decimal_separator', 'dot') === 'comma';
        $number = $comma_decimals ? '\d+(?:,\d+)?|,\d+' : '\d+(?:\.\d+)?|\.\d+';
        $separator = $comma_decimals ? ';' : ',';
        $names = array_merge(array_keys(self::functions()), array_keys(self::constants()));
        usort($names, function ($a, $b) {
            return strlen($b) - strlen($a);
        });
        $words = implode('|', array_map(function ($name) {
            return preg_quote($name, '/');
        }, $names));

        $this->tokens = [];
        $offset = 0;
        $length = strlen($expression);
        while ($offset < $length) {
            if (!preg_match('/\G\s*(?:(' . $number . ')|(' . $words . ')(?![a-z])|([-+*\/^!()×÷])|(' . preg_quote($separator, '/') . '))\s*/u', $expression, $m, 0, $offset)) {
                return false;
            }
            if (isset($m[1]) && $m[1] !== '') {
                $this->tokens[] = ['num', (float) str_replace(',', '.', $m[1])];
            } elseif (isset($m[2]) && $m[2] !== '') {
                $this->tokens[] = [isset(self::constants()[$m[2]]) ? 'const' : 'func', $m[2]];
            } elseif (isset($m[3]) && $m[3] !== '') {
                $this->tokens[] = ['op', str_replace(['×', '÷'], ['*', '/'], $m[3])];
            } else {
                $this->tokens[] = ['sep', ','];
            }
            $offset += strlen($m[0]);
        }

        return !empty($this->tokens);
    }


    public function processQuery()
    {
        if (empty($this->tokens) && !$this->tokenize($this->prepare($this->query))) {
            return $this->output(['error' => $this->lang['invalid']]);
        }

        $result = $this->evaluate();
        if ($result === null) {
            return $this->output(['error' => $this->error ?: $this->lang['invalid']]);
        }

        $data = ['result' => $result, 'unit' => $this->degrees ? 'degrees' : 'radians'];

        // trigonometry: also show the result in the other angle unit
        if ($this->uses_trig) {
            $this->degrees = !$this->degrees;
            $this->error = '';
            $other = $this->evaluate();
            if ($other !== null) {
                $data['other'] = $other;
                $data['other_unit'] = $this->degrees ? 'degrees' : 'radians';
            }
        }

        return $this->output($data);
    }


    /**
     * Evaluate the tokens
     *
     * @return float|null
     */
    private function evaluate()
    {
        $this->pos = 0;
        $this->uses_trig = false;
        try {
            $value = $this->parseExpression();
            if ($this->pos !== count($this->tokens)) {
                return null;
            }
        } catch (\Throwable $th) {
            $this->error = $th->getMessage() ?: $this->lang['invalid'];
            return null;
        }

        if (is_nan($value)) {
            $this->error = $this->error ?: $this->lang['not_real'];
            return null;
        }
        if (is_infinite($value)) {
            $this->error = $this->error ?: $this->lang['infinite'];
            return null;
        }

        // remove floating point noise: sin 30 is 0.49999999999999994
        $value = (float) sprintf('%.12g', $value);
        return $value == 0 ? 0.0 : $value;
    }


    private function peek()
    {
        return isset($this->tokens[$this->pos]) ? $this->tokens[$this->pos] : null;
    }


    private function isOp($token, $ops)
    {
        return $token && $token[0] === 'op' && in_array($token[1], (array) $ops, true);
    }


    private function expect($op)
    {
        if (!$this->isOp($this->peek(), $op)) {
            throw new \RuntimeException($this->lang['invalid']);
        }
        $this->pos++;
    }


    // expression := term (('+' | '-') term)*
    private function parseExpression()
    {
        $value = $this->parseTerm();
        while ($this->isOp($this->peek(), ['+', '-'])) {
            $op = $this->tokens[$this->pos++][1];
            $right = $this->parseTerm();
            $value = $op === '+' ? $value + $right : $value - $right;
        }
        return $value;
    }


    // term := unary (('*' | '/' | implicit) unary)*
    private function parseTerm()
    {
        $value = $this->parseUnary();
        while (true) {
            $token = $this->peek();
            if ($this->isOp($token, ['*', '/'])) {
                $this->pos++;
                $right = $this->parseUnary();
                if ($token[1] === '/' && $right == 0) {
                    throw new \RuntimeException($this->lang['division_zero']);
                }
                $value = $token[1] === '*' ? $value * $right : $value / $right;
            } elseif ($token && (in_array($token[0], ['num', 'const', 'func'], true) || $this->isOp($token, '('))) {
                // implicit multiplication: 2pi, 2(3), 2 sin 30
                $value = $value * $this->parseUnary();
            } else {
                return $value;
            }
        }
    }


    // unary := ('-' | '+') unary | power
    private function parseUnary()
    {
        if ($this->isOp($this->peek(), ['-', '+'])) {
            $op = $this->tokens[$this->pos++][1];
            $value = $this->parseUnary();
            return $op === '-' ? -$value : $value;
        }
        return $this->parsePower();
    }


    // power := postfix ('^' unary)?
    private function parsePower()
    {
        $base = $this->parsePostfix();
        if ($this->isOp($this->peek(), '^')) {
            $this->pos++;
            return pow($base, $this->parseUnary());
        }
        return $base;
    }


    // postfix := primary '!'*
    private function parsePostfix()
    {
        $value = $this->parsePrimary();
        while ($this->isOp($this->peek(), '!')) {
            $this->pos++;
            $value = $this->factorial($value);
        }
        return $value;
    }


    private function parsePrimary()
    {
        $token = $this->peek();
        if (!$token) {
            throw new \RuntimeException($this->lang['invalid']);
        }

        if ($token[0] === 'num') {
            $this->pos++;
            return $token[1];
        }
        if ($token[0] === 'const') {
            $this->pos++;
            return self::constants()[$token[1]];
        }
        if ($this->isOp($token, '(')) {
            $this->pos++;
            $value = $this->parseExpression();
            $this->expect(')');
            return $value;
        }
        if ($token[0] === 'func') {
            $this->pos++;
            return $this->callFunction($token[1], $this->parseArguments());
        }

        throw new \RuntimeException($this->lang['invalid']);
    }


    /**
     * Arguments in parentheses, or a single operand: sin 30, sqrt 16
     *
     * @return array
     */
    private function parseArguments()
    {
        if (!$this->isOp($this->peek(), '(')) {
            return [$this->parseUnaryOperand()];
        }

        $this->pos++;
        $arguments = [$this->parseExpression()];
        while (($token = $this->peek()) && $token[0] === 'sep') {
            $this->pos++;
            $arguments[] = $this->parseExpression();
        }
        $this->expect(')');
        return $arguments;
    }


    // operand of a function without parentheses: sin -30, sqrt 2^4
    private function parseUnaryOperand()
    {
        if ($this->isOp($this->peek(), ['-', '+'])) {
            $op = $this->tokens[$this->pos++][1];
            $value = $this->parseUnaryOperand();
            return $op === '-' ? -$value : $value;
        }
        return $this->parsePower();
    }


    private function factorial($value)
    {
        if ($value < 0 || floor($value) != $value) {
            throw new \RuntimeException($this->lang['factorial']);
        }
        if ($value > 170) {
            throw new \RuntimeException($this->lang['infinite']);
        }
        $result = 1.0;
        for ($i = 2; $i <= $value; $i++) {
            $result *= $i;
        }
        return $result;
    }


    private function callFunction($name, array $args)
    {
        [$min, $max] = self::functions()[$name];
        if (count($args) < $min || count($args) > $max) {
            throw new \RuntimeException($this->lang['invalid']);
        }

        $x = $args[0];
        $toRad = function ($value) {
            return $this->degrees ? deg2rad($value) : $value;
        };
        $fromRad = function ($value) {
            return $this->degrees ? rad2deg($value) : $value;
        };

        if (in_array($name, ['sin', 'cos', 'tan', 'asin', 'acos', 'atan'], true)) {
            $this->uses_trig = true;
        }

        switch ($name) {
            case 'sin':
                return sin($toRad($x));
            case 'cos':
                return cos($toRad($x));
            case 'tan':
                // tan 90° is undefined, floats would give 1.6e16
                if ($this->degrees && fmod(abs($x) - 90, 180) == 0) {
                    throw new \RuntimeException($this->lang['undefined']);
                }
                return tan($toRad($x));
            case 'asin':
                return $fromRad(asin($x));
            case 'acos':
                return $fromRad(acos($x));
            case 'atan':
                return $fromRad(atan($x));
            case 'sinh':
                return sinh($x);
            case 'cosh':
                return cosh($x);
            case 'tanh':
                return tanh($x);
            case 'asinh':
                return asinh($x);
            case 'acosh':
                return acosh($x);
            case 'atanh':
                return atanh($x);
            case 'log':
                if (isset($args[1])) {
                    return log($x) / log($args[1]);
                }
                return log10($x);
            case 'log10':
                return log10($x);
            case 'log2':
                return log($x, 2);
            case 'ln':
                return log($x);
            case 'exp':
                return exp($x);
            case 'sqrt':
                return sqrt($x);
            case 'cbrt':
                return $x < 0 ? -pow(-$x, 1 / 3) : pow($x, 1 / 3);
            case 'root':
                return $x < 0 && fmod($args[1], 2) == 1 ? -pow(-$x, 1 / $args[1]) : pow($x, 1 / $args[1]);
            case 'pow':
                return pow($x, $args[1]);
            case 'abs':
                return abs($x);
            case 'ceil':
                return ceil($x);
            case 'floor':
                return floor($x);
            case 'round':
            case 'near':
                return round($x);
            case 'rint':
                return round($x, 0, PHP_ROUND_HALF_EVEN);
            case 'trunc':
                return $x < 0 ? ceil($x) : floor($x);
            case 'sign':
                return $x <=> 0;
            case 'dtor':
                return deg2rad($x);
            case 'rtod':
                return rad2deg($x);
            case 'min':
                return min($args);
            case 'max':
                return max($args);
        }

        throw new \RuntimeException($this->lang['invalid']);
    }


    public function output($data)
    {
        if (isset($data['error'])) {
            return [[
                'title' => $data['error'],
                'subtitle' => $this->query,
                'valid' => false,
            ]];
        }

        $items = [];
        foreach ([['result', 'unit'], ['other', 'other_unit']] as [$key, $unit]) {
            if (!isset($data[$key])) {
                continue;
            }
            $value = $this->formatNumber($data[$key], -1);
            $subtitle = $this->query;
            if ($this->uses_trig || $key === 'other') {
                $subtitle .= ' (' . $this->lang[$data[$unit]] . ')';
            }
            $items[] = [
                'title' => $value,
                'subtitle' => $subtitle,
                'arg' => $value,
                'valid' => true,
                'mods' => [
                    'cmd' => [
                        'valid' => true,
                        'arg' => $this->unformatNumber($value),
                        'subtitle' => $this->lang['cmd'],
                    ],
                ],
            ];
        }

        return $items;
    }
}
