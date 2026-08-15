<?php

declare(strict_types=1);

namespace App;

final class ModerationService
{
    /** Local rules are the first, fast layer. They do not replace provider + human review. */
    private const BLOCKED_PATTERNS = [
        '/\b(porn(?:o|ografie)?|xxx|sex\s*explicit|nuduri?|onlyfans|materiale?\s+erotice?)\b/iu' => 'conținut sexual explicit',
        '/\b(sex\s+cu\s+minor|copil(?:ă|a)?\s+dezbrăcat|poze\s+intime\s+cu\s+(?:minori|elevi)|grooming)\b/iu' => 'exploatarea sexuală a minorilor',
        '/\b(cocain[ăa]|heroin[ăa]|metamfetamin[ăa]|fentanil|v(?:â|a)nd\s+droguri|cump[ăa]r\s+droguri|dealer\s+de\s+droguri)\b/iu' => 'vânzarea sau promovarea drogurilor',
        '/\b(ucide[- ]te|sinucide[- ]te|te\s+omor|amenin[țt]\s+cu\s+moartea|cum\s+să\s+fac\s+o\s+bombă)\b/iu' => 'amenințări, auto-vătămare sau violență',
        '/\b(v(?:â|a)nd\s+(?:armă|arme|pistol)|cump(?:ă|a)r\s+(?:armă|arme|pistol))\b/iu' => 'comerț cu arme',
    ];

    public function __construct(private readonly array $config, private readonly string $environment)
    {
    }

    public function comment(string $text): array
    {
        $language = ProfanityFilter::detectLanguage($text);
        if ($language !== null) {
            return [
                'decision' => 'rejected',
                'reason' => 'limbaj ofensator detectat în ' . $language,
                'provider' => 'local-profanity-filter',
                'score' => 1.0,
                'categories' => ['profanity', $language],
            ];
        }
        return $this->text($text);
    }

    public function text(string $text): array
    {
        if ($text === '') {
            return $this->approved('local-rules');
        }
        foreach (self::BLOCKED_PATTERNS as $pattern => $reason) {
            if (preg_match($pattern, $text)) {
                return ['decision' => 'rejected', 'reason' => $reason, 'provider' => 'local-rules', 'score' => 1.0, 'categories' => [$reason]];
            }
        }

        if (!empty($this->config['openai_api_key'])) {
            return $this->openAi([['type' => 'text', 'text' => $text]]);
        }
        if (!empty($this->config['endpoint'])) {
            return $this->genericRemote(['type' => 'text', 'text' => $text]);
        }
        return $this->approved('local-rules');
    }

    public function image(string $path, string $mime): array
    {
        if ($mime === 'image/gif') {
            return [
                'decision' => 'pending',
                'reason' => 'Imaginea GIF animată necesită verificarea tuturor cadrelor de către un moderator.',
                'provider' => 'mandatory-animation-review',
                'score' => null,
                'categories' => ['animation', 'manual-review'],
            ];
        }
        $bytes = @file_get_contents($path);
        if ($bytes === false) {
            return $this->fallback('Fișierul nu a putut fi citit.');
        }

        if (!empty($this->config['openai_api_key'])) {
            $decision = $this->openAi([[
                'type' => 'image_url',
                'image_url' => ['url' => 'data:' . $mime . ';base64,' . base64_encode($bytes)],
            ]]);
            return $this->requireImageReview($decision);
        }
        if (!empty($this->config['endpoint'])) {
            $decision = $this->genericRemote([
                'type' => 'image',
                'mime' => $mime,
                'content_base64' => base64_encode($bytes),
                'categories' => ['sexual', 'minors', 'drugs', 'violence', 'weapons'],
            ]);
            return $this->requireImageReview($decision);
        }

        return $this->fallback('Imaginea așteaptă verificarea de siguranță.');
    }

    public function video(string $path, string $mime): array
    {
        // The configured image/text provider does not inspect an entire video or its audio.
        // Videos therefore never auto-publish; a moderator must review them.
        return [
            'decision' => 'pending',
            'reason' => 'Videoclipul așteaptă verificarea umană a imaginilor și sunetului.',
            'provider' => 'mandatory-video-review',
            'score' => null,
            'categories' => ['video', 'manual-review'],
        ];
    }

    private function openAi(array $input): array
    {
        $payload = ['model' => $this->config['openai_model'] ?? 'omni-moderation-latest', 'input' => $input];
        $decoded = $this->request(
            (string) ($this->config['openai_endpoint'] ?? 'https://api.openai.com/v1/moderations'),
            $payload,
            (string) $this->config['openai_api_key']
        );
        $result = $decoded['results'][0] ?? null;
        if (!is_array($result) || !isset($result['flagged'])) {
            return $this->fallback('Serviciul automat de siguranță nu a răspuns.');
        }

        $categories = [];
        foreach (($result['categories'] ?? []) as $category => $flagged) {
            if ($flagged) {
                $categories[] = $category;
            }
        }
        $scores = array_map('floatval', is_array($result['category_scores'] ?? null) ? $result['category_scores'] : []);
        $score = $scores ? max($scores) : 0.0;
        return [
            'decision' => $result['flagged'] ? 'rejected' : 'approved',
            'reason' => $result['flagged'] ? 'Detectat: ' . implode(', ', $categories) : null,
            'provider' => 'openai-moderation',
            'score' => $score,
            'categories' => $categories,
            'category_scores' => $scores,
        ];
    }

    private function genericRemote(array $payload): array
    {
        $decoded = $this->request((string) $this->config['endpoint'], $payload, (string) ($this->config['token'] ?? ''));
        if (!is_array($decoded) || !in_array($decoded['decision'] ?? '', ['approved', 'pending', 'rejected'], true)) {
            return $this->fallback('Serviciul de moderare nu a răspuns.');
        }
        return [
            'decision' => $decoded['decision'],
            'reason' => $decoded['reason'] ?? null,
            'provider' => $decoded['provider'] ?? 'remote',
            'score' => isset($decoded['score']) ? (float) $decoded['score'] : null,
            'categories' => $decoded['categories'] ?? [],
        ];
    }

    private function request(string $endpoint, array $payload, string $token): ?array
    {
        $headers = "Content-Type: application/json\r\nAccept: application/json\r\n";
        if ($token !== '') {
            $headers .= 'Authorization: Bearer ' . $token . "\r\n";
        }
        $context = stream_context_create(['http' => [
            'method' => 'POST',
            'header' => $headers,
            'content' => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'timeout' => (int) ($this->config['timeout_seconds'] ?? 8),
            'ignore_errors' => true,
        ]]);
        $response = @file_get_contents($endpoint, false, $context);
        $decoded = $response ? json_decode($response, true) : null;
        return is_array($decoded) ? $decoded : null;
    }

    private function approved(string $provider): array
    {
        return ['decision' => 'approved', 'reason' => null, 'provider' => $provider, 'score' => 0.0, 'categories' => []];
    }

    private function requireImageReview(array $decision): array
    {
        if (($decision['decision'] ?? '') === 'approved' && !empty($this->config['image_manual_review'])) {
            $decision['decision'] = 'pending';
            $decision['reason'] = 'A trecut filtrul automat și așteaptă confirmarea unui moderator.';
            $decision['provider'] = ($decision['provider'] ?? 'automatic') . '+human-review';
            $decision['categories'] = array_values(array_unique(array_merge($decision['categories'] ?? [], ['manual-review'])));
        }
        return $decision;
    }

    private function fallback(string $reason): array
    {
        return [
            'decision' => !empty($this->config['strict']) ? 'pending' : 'approved',
            'reason' => $reason,
            'provider' => 'fail-closed',
            'score' => null,
            'categories' => ['unverified'],
        ];
    }
}
