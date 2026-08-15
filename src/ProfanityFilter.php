<?php

declare(strict_types=1);

namespace App;

final class ProfanityFilter
{
    /**
     * Terms are kept by language so the user receives a useful, non-repeating
     * explanation. Matching is Unicode-aware and tolerates repeated letters,
     * punctuation, spaces and common leetspeak substitutions.
     */
    private const TERMS = [
        'română' => [
            'pula', 'pule', 'puli', 'pizda', 'pizde', 'muie', 'fut', 'futu', 'fututi', 'futut',
            'fututa', 'fute', 'futi', 'curva', 'curve', 'cacat', 'cacaturi', 'coaie', 'dracu', 'dracul',
        ],
        'engleză' => [
            'fuck', 'fucker', 'fuckers', 'fucking', 'fucked', 'motherfucker', 'motherfuckers',
            'shit', 'shits', 'shitty', 'bullshit', 'bitch', 'bitches', 'asshole', 'assholes',
            'cunt', 'cunts', 'dick', 'dicks', 'bastard', 'bastards', 'wanker', 'wankers', 'prick', 'pricks',
        ],
        'rusă-latină' => [
            'blyat', 'blyad', 'suka', 'cyka', 'nahui', 'nahuy', 'huy', 'hui', 'pizda', 'pizdec',
            'yebat', 'ebat', 'mudak', 'gandon', 'dolboyob', 'pidor',
        ],
    ];

    private const RUSSIAN_TERMS = [
        'бля', 'блядь', 'блять', 'сука', 'суки', 'хуй', 'хуя', 'хуе', 'хуи', 'нахуй',
        'пизда', 'пиздец', 'пизды', 'пизду', 'ебать', 'ебан', 'ебал', 'мудак', 'гандон', 'долбоеб', 'пидор',
    ];

    private const LATIN_REPLACEMENTS = [
        'ă' => 'a', 'â' => 'a', 'î' => 'i', 'ș' => 's', 'ş' => 's', 'ț' => 't', 'ţ' => 't',
        'á' => 'a', 'à' => 'a', 'ä' => 'a', 'é' => 'e', 'è' => 'e', 'ë' => 'e',
        'í' => 'i', 'ì' => 'i', 'ó' => 'o', 'ò' => 'o', 'ö' => 'o', 'ú' => 'u', 'ù' => 'u', 'ü' => 'u',
        '@' => 'a', '$' => 's', '0' => 'o', '1' => 'i', '3' => 'e', '4' => 'a', '5' => 's', '7' => 't',
    ];

    private const CYRILLIC_CONFUSABLES = [
        'a' => 'а', 'b' => 'в', 'c' => 'с', 'e' => 'е', 'h' => 'н', 'k' => 'к',
        'm' => 'м', 'o' => 'о', 'p' => 'р', 't' => 'т', 'x' => 'х', 'y' => 'у', 'ё' => 'е',
    ];

    public static function detectLanguage(string $text): ?string
    {
        if (trim($text) === '') {
            return null;
        }

        $latinText = self::normalize($text);
        foreach (self::TERMS as $language => $terms) {
            if (self::containsAny($latinText, $terms)) {
                return $language === 'rusă-latină' ? 'rusă' : $language;
            }
        }

        $russianText = strtr($latinText, self::CYRILLIC_CONFUSABLES);
        return self::containsAny($russianText, self::RUSSIAN_TERMS) ? 'rusă' : null;
    }

    private static function normalize(string $text): string
    {
        if (class_exists(\Normalizer::class)) {
            $normalized = \Normalizer::normalize($text, \Normalizer::FORM_KC);
            if (is_string($normalized)) {
                $text = $normalized;
            }
        }
        return strtr(mb_strtolower($text, 'UTF-8'), self::LATIN_REPLACEMENTS);
    }

    private static function containsAny(string $text, array $terms): bool
    {
        foreach ($terms as $term) {
            $letters = preg_split('//u', preg_replace('/[^\p{L}\p{N}]+/u', '', $term) ?: '', -1, PREG_SPLIT_NO_EMPTY);
            if (!$letters) {
                continue;
            }
            $flexibleLetters = array_map(
                static fn (string $letter): string => preg_quote($letter, '/') . '+',
                $letters
            );
            $pattern = '/(?<![\p{L}\p{N}])' . implode('[^\p{L}\p{N}]*', $flexibleLetters) . '(?![\p{L}\p{N}])/u';
            if (preg_match($pattern, $text) === 1) {
                return true;
            }
        }
        return false;
    }
}
