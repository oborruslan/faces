<?php

declare(strict_types=1);

namespace App;

final class GeoGate
{
    public function __construct(private readonly array $config)
    {
    }

    public function clientIp(): string
    {
        if ($this->config['trust_proxy_headers']) {
            foreach (['HTTP_CF_CONNECTING_IP', 'HTTP_X_REAL_IP'] as $header) {
                $value = $_SERVER[$header] ?? '';
                if (filter_var($value, FILTER_VALIDATE_IP)) {
                    return $value;
                }
            }
        }

        $remote = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
        return filter_var($remote, FILTER_VALIDATE_IP) ? $remote : '0.0.0.0';
    }

    public function countryCode(): ?string
    {
        if ($this->isLocal() && $this->config['allow_local_development']) {
            return 'MD';
        }

        if (!$this->config['trust_proxy_headers']) {
            return null;
        }

        foreach ($this->config['country_headers'] as $header) {
            $country = strtoupper(trim((string) ($_SERVER[$header] ?? '')));
            if (preg_match('/^[A-Z]{2}$/', $country)) {
                return $country;
            }
        }

        return null;
    }

    public function isMoldovanIp(): bool
    {
        return $this->countryCode() === 'MD';
    }

    public function isLocal(): bool
    {
        $ip = $this->clientIp();
        return in_array($ip, ['127.0.0.1', '::1'], true)
            || filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;
    }

    public function normalizeMoldovanPhone(string $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';
        if (str_starts_with($digits, '0') && strlen($digits) === 9) {
            $digits = '373' . substr($digits, 1);
        } elseif (strlen($digits) === 8) {
            $digits = '373' . $digits;
        }

        $normalized = '+' . $digits;
        return preg_match('/^\+373[67]\d{7}$/', $normalized) ? $normalized : null;
    }

    public function hashIp(): string
    {
        return hash_hmac('sha256', $this->clientIp(), $this->config['ip_hash_key']);
    }
}
