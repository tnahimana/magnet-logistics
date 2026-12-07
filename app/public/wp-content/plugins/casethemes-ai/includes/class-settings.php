<?php
namespace CaseThemes\AI;
if (!defined('ABSPATH')) { exit; }

final class Settings {
    public static function defaults(): array {
        return ['provider' => 'openai', 'image_provider' => 'openai', 'hourly_limit' => 30,
            'profile' => ['name' => '', 'industry' => '', 'services' => '', 'audience' => '',
                'facts' => '', 'language' => 'English', 'tone' => 'Professional and welcoming'],
            'providers' => []];
    }
    public static function get(): array {
        return array_replace_recursive(self::defaults(), (array) get_option('ctai_settings', []));
    }
    public static function catalog(): array {
        return [
            'openai' => ['name' => 'OpenAI', 'text' => 'gpt-4.1-mini', 'image' => 'gpt-image-1', 'keys_url' => 'https://platform.openai.com/api-keys'],
            'google' => ['name' => 'Google Gemini', 'text' => 'gemini-2.5-flash', 'image' => 'gemini-3.1-flash-image-preview', 'keys_url' => 'https://aistudio.google.com/apikey'],
            'anthropic' => ['name' => 'Anthropic Claude', 'text' => 'claude-sonnet-4-5', 'image' => '', 'keys_url' => 'https://console.anthropic.com/settings/keys'],
            'deepseek' => ['name' => 'DeepSeek', 'text' => 'deepseek-flash', 'image' => '', 'keys_url' => 'https://platform.deepseek.com/api_keys'],
            'xai' => ['name' => 'xAI / Grok', 'text' => 'grok-4', 'image' => 'grok-imagine-image', 'keys_url' => 'https://console.x.ai'],
        ];
    }
    private static function cipher_key(): string {
        return hash('sha256', wp_salt('auth') . '|casethemes-ai|' . get_current_blog_id(), true);
    }
    public static function encrypt(string $key): string {
        if (!function_exists('openssl_encrypt')) { throw new \RuntimeException('OpenSSL is required to store API keys.'); }
        $iv = random_bytes(12);
        $encrypted = openssl_encrypt($key, 'aes-256-gcm', self::cipher_key(), OPENSSL_RAW_DATA, $iv, $tag);
        if ($encrypted === false) { throw new \RuntimeException('Could not encrypt API key.'); }
        return base64_encode($iv . $tag . $encrypted);
    }
    public static function key(string $provider): string {
        $entry = self::get()['providers'][$provider] ?? [];
        $data = base64_decode($entry['secret'] ?? '', true);
        if (!$data || strlen($data) < 29 || !function_exists('openssl_decrypt')) { return ''; }
        return (string) openssl_decrypt(substr($data, 28), 'aes-256-gcm', self::cipher_key(), OPENSSL_RAW_DATA, substr($data, 0, 12), substr($data, 12, 16));
    }
    public static function public_data(): array {
        $settings = self::get();
        foreach (self::catalog() as $id => $info) {
            $entry = $settings['providers'][$id] ?? [];
            $settings['providers'][$id] = ['configured' => self::key($id) !== '',
                'text_model' => $entry['text_model'] ?? $info['text'],
                'image_model' => $entry['image_model'] ?? $info['image']];
        }
        return $settings;
    }
    public static function save(array $input): array {
        $settings = self::get();
        $catalog = self::catalog();
        foreach (['provider', 'image_provider'] as $key) {
            if (isset($input[$key])) {
                if (!isset($catalog[$input[$key]]) || ($key === 'image_provider' && !$catalog[$input[$key]]['image'])) {
                    throw new \InvalidArgumentException('Unsupported provider.');
                }
                $settings[$key] = $input[$key];
            }
        }
        if (isset($input['hourly_limit'])) { $settings['hourly_limit'] = max(1, min(200, (int) $input['hourly_limit'])); }
        foreach (self::defaults()['profile'] as $field => $default) {
            if (isset($input['profile'][$field])) {
                $settings['profile'][$field] = mb_substr(sanitize_textarea_field($input['profile'][$field]), 0, 5000);
            }
        }
        foreach ($catalog as $id => $info) {
            if (!isset($input['providers'][$id])) { continue; }
            $entry = (array) $input['providers'][$id];
            if (!empty($entry['remove_key'])) { unset($settings['providers'][$id]['secret']); }
            elseif (!empty($entry['key'])) {
                $key = trim((string) $entry['key']);
                if (strlen($key) > 512 || preg_match('/\s/', $key)) { throw new \InvalidArgumentException('Invalid API key format.'); }
                $settings['providers'][$id]['secret'] = self::encrypt($key);
            }
            foreach (['text_model', 'image_model'] as $field) {
                if (isset($entry[$field])) {
                    $model = trim((string) $entry[$field]);
                    if ($model && !preg_match('/^[a-zA-Z0-9._:\/-]{1,120}$/', $model)) { throw new \InvalidArgumentException('Invalid model ID.'); }
                    $settings['providers'][$id][$field] = $model;
                }
            }
        }
        update_option('ctai_settings', $settings, false);
        return self::public_data();
    }
    public static function model(string $provider, string $kind = 'text'): string {
        return self::get()['providers'][$provider][$kind . '_model'] ?? (self::catalog()[$provider][$kind] ?? '');
    }
}
