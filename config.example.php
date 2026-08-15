<?php

declare(strict_types=1);

return [
    'app' => [
        'name' => getenv('APP_NAME') ?: 'Moldova Faces',
        'env' => getenv('APP_ENV') ?: 'local',
        'url' => rtrim(getenv('APP_URL') ?: 'http://127.0.0.1:8080', '/'),
        'timezone' => getenv('APP_TIMEZONE') ?: 'Europe/Chisinau',
        'session_name' => getenv('SESSION_NAME') ?: 'moldova_faces_session',
        'seed_demo' => filter_var(getenv('SEED_DEMO') ?: 'true', FILTER_VALIDATE_BOOL),
    ],
    'database' => [
        'dsn' => getenv('DB_DSN') ?: 'sqlite:' . __DIR__ . '/storage/faces.sqlite',
        'user' => getenv('DB_USER') ?: null,
        'password' => getenv('DB_PASSWORD') ?: null,
    ],
    'registration' => [
        // Trust country headers only when a known reverse proxy overwrites them.
        'trust_proxy_headers' => filter_var(getenv('TRUST_PROXY_HEADERS') ?: 'false', FILTER_VALIDATE_BOOL),
        'country_headers' => ['HTTP_CF_IPCOUNTRY', 'HTTP_X_VERCEL_IP_COUNTRY', 'HTTP_X_COUNTRY_CODE'],
        'allow_local_development' => filter_var(getenv('ALLOW_LOCAL_REGISTRATION') ?: 'true', FILTER_VALIDATE_BOOL),
        'minimum_age' => (int) (getenv('MINIMUM_AGE') ?: 16),
        'ip_hash_key' => getenv('APP_KEY') ?: 'local-development-key-change-in-production',
    ],
    'uploads' => [
        'directory' => __DIR__ . '/storage/uploads',
        'max_bytes' => (int) (getenv('UPLOAD_MAX_BYTES') ?: 8 * 1024 * 1024),
        'max_image_bytes' => (int) (getenv('UPLOAD_MAX_IMAGE_BYTES') ?: 8 * 1024 * 1024),
        'max_profile_image_bytes' => (int) (getenv('UPLOAD_MAX_PROFILE_IMAGE_BYTES') ?: 20 * 1024 * 1024),
        'max_video_bytes' => (int) (getenv('UPLOAD_MAX_VIDEO_BYTES') ?: 120 * 1024 * 1024),
        'allowed_mime' => ['image/jpeg', 'image/png', 'image/webp'],
        'allowed_image_mime' => ['image/jpeg', 'image/png', 'image/webp', 'image/gif'],
        'allowed_video_mime' => ['video/mp4', 'video/webm', 'video/quicktime'],
    ],
    'moderation' => [
        // Local only: profile avatars/backgrounds that need manual review appear immediately.
        'local_profile_media_auto_approve' => filter_var(getenv('LOCAL_PROFILE_MEDIA_AUTO_APPROVE') ?: 'true', FILTER_VALIDATE_BOOL),
        // In production, media stays pending when no moderation provider answers.
        'strict' => filter_var(getenv('MODERATION_STRICT') ?: 'true', FILTER_VALIDATE_BOOL),
        'endpoint' => getenv('MODERATION_ENDPOINT') ?: null,
        'token' => getenv('MODERATION_TOKEN') ?: null,
        'openai_api_key' => getenv('OPENAI_API_KEY') ?: null,
        'openai_endpoint' => getenv('OPENAI_MODERATION_ENDPOINT') ?: 'https://api.openai.com/v1/moderations',
        'openai_model' => getenv('OPENAI_MODERATION_MODEL') ?: 'omni-moderation-latest',
        'image_manual_review' => filter_var(getenv('MODERATION_IMAGE_MANUAL_REVIEW') ?: 'true', FILTER_VALIDATE_BOOL),
        'video_manual_review' => true,
        'timeout_seconds' => (int) (getenv('MODERATION_TIMEOUT') ?: 8),
    ],
    'sms' => [
        // Expected request: {"to":"+373...","message":"...","sender":"..."}.
        'endpoint' => getenv('SMS_API_URL') ?: null,
        'token' => getenv('SMS_API_TOKEN') ?: null,
        'sender' => getenv('SMS_SENDER') ?: 'MDFaces',
    ],
];
