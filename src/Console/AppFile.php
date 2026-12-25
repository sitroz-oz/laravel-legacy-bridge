<?php

namespace Sitroz\LaraBridge\Console;

/**
 * Adds LaraBridge to the content of bootstrap/app.php and takes it back out, leaving the rest untouched.
 *
 * Two forms of the file are supported:
 *  - up to Laravel 10: "$app = new Application(...); ... return $app;"
 *  - since Laravel 11: "return Application::configure(...)->create();"
 *    It becomes "$app = Application::configure(...)->create(); ... return $app; // LaraBridge"
 */
class AppFile
{
    const INIT_CALL = 'LaraBridge::init';
    const ADDED_RETURN = 'return $app; // LaraBridge';

    /**
     * @param string $content
     * @return bool
     */
    public static function isPatched($content)
    {
        return strpos($content, self::INIT_CALL) !== FALSE;
    }

    /**
     * @param string $content
     * @return string|null NULL if there is no place for our code
     */
    public static function patch($content)
    {
        $eol = strpos($content, "\r\n") === FALSE ? "\n" : "\r\n";
        $tokens = self::tokens($content);

        $return = self::findLast($tokens, function ($token) {
            return $token['id'] === T_RETURN;
        });
        if ($return === NULL) {
            return NULL;
        }
        for ($last = $return; isset($tokens[$last]); $last++) {
            if ($tokens[$last]['text'] === ';' && $tokens[$last]['depth'] === 0) {
                break;
            }
        }
        if (!isset($tokens[$last])) {
            return NULL;
        }

        $start = $tokens[$return]['start'];
        $end = $tokens[$last]['end'];

        if ($last === $return + 2 && $tokens[$return + 1]['text'] === '$app') {
            // on the next line after the previous statement
            $position = $start;
            if ($return > 0) {
                $newLine = strpos($content, "\n", $tokens[$return - 1]['end']);
                if ($newLine !== FALSE && $newLine < $start) {
                    $position = $newLine + 1;
                }
            }

            return substr($content, 0, $position).self::block($eol).substr($content, $position);
        }

        $expression = $start + strlen('return');

        return substr($content, 0, $start).
            '$app ='.substr($content, $expression, $end - $expression).
            $eol.self::block($eol).$eol.self::ADDED_RETURN.
            substr($content, $end);
    }

    /**
     * @param string $content
     * @return string|null NULL if our code was changed too much to be removed automatically
     */
    public static function unpatch($content)
    {
        foreach (["\n", "\r\n"] as $eol) {
            $code = $eol.self::block($eol).$eol.self::ADDED_RETURN;
            $position = strpos($content, $code);
            if ($position !== FALSE) {
                $before = substr($content, 0, $position);
                $after = substr($content, $position + strlen($code));
                $original = self::assignmentToReturn($before);

                return $original === NULL
                    ? $before.$eol.$eol.'return $app;'.$after
                    : $original.$after;
            }

            $position = strpos($content, self::block($eol));
            if ($position !== FALSE) {
                return substr($content, 0, $position).substr($content, $position + strlen(self::block($eol)));
            }
        }

        // the block was edited: remove at least the code
        $content = preg_replace(
            '/^[ \t]*if\s*\(\s*class_exists\(\s*\\\\?Sitroz\\\\LaraBridge\\\\LaraBridge::class\s*\)\s*\)\s*'.
            '\{\s*\\\\?Sitroz\\\\LaraBridge\\\\LaraBridge::init\(\s*\$app\s*\);\s*\}[ \t]*(\r?\n)?/m',
            '',
            $content
        );

        return self::isPatched($content) ? NULL : str_replace(self::ADDED_RETURN, 'return $app;', $content);
    }

    /**
     * Turn the last statement "$app = ...;" back to "return ...;"
     *
     * @param string $content
     * @return string|null NULL if the last statement is something else
     */
    private static function assignmentToReturn($content)
    {
        $tokens = self::tokens($content);
        $last = count($tokens) - 1;
        if ($last < 0 || $tokens[$last]['text'] !== ';') {
            return NULL;
        }

        // the statement begins after the previous top level ";"
        $first = $last;
        while ($first > 0 && !($tokens[$first - 1]['text'] === ';' && $tokens[$first - 1]['depth'] === 0)) {
            $first--;
        }
        if ($tokens[$first]['text'] !== '$app' || $tokens[$first + 1]['text'] !== '=') {
            return NULL;
        }

        return substr($content, 0, $tokens[$first]['start']).'return'.substr($content, $tokens[$first + 1]['end']);
    }

    /**
     * @param string $eol
     * @return string
     */
    private static function block($eol)
    {
        $block = file_get_contents(__DIR__.'/../../bootstrap/app_extra_code');

        return str_replace("\n", $eol, str_replace("\r\n", "\n", $block));
    }

    /**
     * Index of the last top level token accepted by the callback.
     *
     * @param array $tokens
     * @param callable $accept
     * @return int|null
     */
    private static function findLast(array $tokens, $accept)
    {
        for ($i = count($tokens) - 1; $i >= 0; $i--) {
            if ($tokens[$i]['depth'] === 0 && $accept($tokens[$i])) {
                return $i;
            }
        }

        return NULL;
    }

    /**
     * Significant tokens with their positions and nesting depth.
     *
     * @param string $content
     * @return array
     */
    private static function tokens($content)
    {
        $tokens = [];
        $offset = $depth = 0;
        $attribute = defined('T_ATTRIBUTE') ? T_ATTRIBUTE : NULL; // "#[", PHP 8

        foreach (token_get_all($content) as $token) {
            $id = is_array($token) ? $token[0] : NULL;
            $text = is_array($token) ? $token[1] : $token;
            $start = $offset;
            $offset += strlen($text);

            if (in_array($id, [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT, T_OPEN_TAG], TRUE)) {
                continue;
            }
            if ($id === NULL && in_array($text, ['}', ')', ']'], TRUE)) {
                $depth--;
            }
            $tokens[] = ['id' => $id, 'text' => $text, 'start' => $start, 'end' => $offset, 'depth' => $depth];
            if (($id === NULL && in_array($text, ['{', '(', '['], TRUE))
                || $id === T_CURLY_OPEN
                || $id === T_DOLLAR_OPEN_CURLY_BRACES
                || ($id !== NULL && $id === $attribute)
            ) {
                $depth++;
            }
        }

        return $tokens;
    }
}
