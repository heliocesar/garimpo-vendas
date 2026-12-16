<?php

namespace App\Services;

class BusinessNameSanitizer
{
    private const int MAX_LENGTH = 35;

    /**
     * @var list<string>
     */
    private const array PARTICLES = ['da', 'de', 'do', 'dos', 'das', 'e', 'em', 'a', 'o', 'as', 'os', 'para', 'por'];

    /**
     * @var list<string>
     */
    private const array SEPARATORS = [' - ', ' | ', ' • ', ' : ', ' – ', ' — '];

    public function clean(string $raw): string
    {
        $name = $this->normalizeWhitespace($raw);

        if ($name === '') {
            return '';
        }

        $name = $this->stripWrappingQuotes($name);
        $name = $this->removeLegalSuffixes($name);
        $name = $this->cutSeoTail($name);
        $name = str_replace(self::SEPARATORS, ' ', $name);
        $name = $this->normalizeWhitespace($name);

        if ($name === '') {
            $name = $this->normalizeWhitespace($raw);
        }

        $name = $this->normalizeCase($name);

        if (mb_strlen($name, 'UTF-8') > self::MAX_LENGTH) {
            $name = $this->shorten($name);
        }

        return $name;
    }

    private function stripWrappingQuotes(string $name): string
    {
        return trim($name, " \t\n\r\0\x0B\"'«»“”");
    }

    private function removeLegalSuffixes(string $name): string
    {
        $pattern = '/[\s,.\-]*\b(?:ltda\.?|l\.t\.d\.a\.?|eireli|epp|mei\b|s\/a|s\.a\.?|ss|sa|me)\b\.?/iu';
        $current = $name;

        for ($i = 0; $i < 6; $i++) {
            $next = trim((string) preg_replace($pattern, '', $current));
            $next = rtrim($this->normalizeWhitespace($next), ' -,|.');

            if ($next === $current) {
                break;
            }

            $current = $next;
        }

        return $current;
    }

    private function cutSeoTail(string $name): string
    {
        foreach (self::SEPARATORS as $separator) {
            if (! str_contains($name, $separator)) {
                continue;
            }

            $first = trim(explode($separator, $name, 2)[0]);
            $words = preg_split('/\s+/u', $first) ?: [];

            if (count(array_filter($words)) >= 2) {
                return $first;
            }
        }

        return $name;
    }

    private function normalizeCase(string $value): string
    {
        if ($this->shouldTitleCase($value)) {
            return $this->titleCasePt($value);
        }

        $words = preg_split('/\s+/u', $value) ?: [];
        $out = [];

        foreach ($words as $word) {
            $letters = preg_replace('/[^\p{L}]+/u', '', $word) ?? '';

            if ($letters !== '' && mb_strlen($letters, 'UTF-8') > 1 && $letters === mb_strtoupper($letters, 'UTF-8')) {
                $out[] = $this->titleCasePt($word);

                continue;
            }

            $out[] = $word;
        }

        return implode(' ', $out);
    }

    private function shouldTitleCase(string $value): bool
    {
        $letters = preg_replace('/[^\p{L}]+/u', '', $value) ?? '';

        if ($letters === '' || mb_strlen($letters, 'UTF-8') < 3) {
            return false;
        }

        $upper = preg_replace('/[^\p{Lu}]+/u', '', $letters) ?? '';

        return (mb_strlen($upper, 'UTF-8') / mb_strlen($letters, 'UTF-8')) >= 0.65;
    }

    private function titleCasePt(string $value): string
    {
        $words = preg_split('/\s+/u', mb_strtolower($value, 'UTF-8')) ?: [];
        $out = [];

        foreach ($words as $index => $word) {
            if ($word === '') {
                continue;
            }

            if ($index > 0 && in_array($word, self::PARTICLES, true)) {
                $out[] = $word;

                continue;
            }

            $out[] = mb_strtoupper(mb_substr($word, 0, 1, 'UTF-8'), 'UTF-8')
                .mb_substr($word, 1, null, 'UTF-8');
        }

        return implode(' ', $out);
    }

    private function shorten(string $name): string
    {
        $three = $this->takeMainWords($name, 3);

        if (mb_strlen($three, 'UTF-8') <= self::MAX_LENGTH) {
            return $three;
        }

        return $this->takeMainWords($name, 2);
    }

    private function takeMainWords(string $name, int $maxMain): string
    {
        $words = preg_split('/\s+/u', $name) ?: [];
        $particles = array_flip(self::PARTICLES);
        $main = 0;
        $taken = [];

        foreach ($words as $word) {
            if (preg_match('/^[-|•:–—]+$/u', $word)) {
                continue;
            }

            $taken[] = $word;
            $key = mb_strtolower($word, 'UTF-8');

            if (count($taken) === 1 || ! isset($particles[$key])) {
                $main++;
            }

            if ($main >= $maxMain) {
                break;
            }
        }

        return implode(' ', $taken);
    }

    private function normalizeWhitespace(string $value): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $value));
    }
}
