<?php
namespace CaseThemes\AI;
if (!defined('ABSPATH')) { exit; }

final class Providers {
    private const HOSTS = ['openai' => 'https://api.openai.com/v1', 'anthropic' => 'https://api.anthropic.com/v1',
        'deepseek' => 'https://api.deepseek.com', 'xai' => 'https://api.x.ai/v1', 'google' => 'https://generativelanguage.googleapis.com/v1beta'];

    private static function request(string $provider, string $path, ?array $body = null, int $timeout = 60): array {
        if (!isset(self::HOSTS[$provider])) { throw new \InvalidArgumentException('Unknown AI provider.'); }
        $key = Settings::key($provider);
        if (!$key) { throw new \RuntimeException('Add an API key for this provider in Settings first.'); }
        $headers = ['Content-Type' => 'application/json'];
        if ($provider === 'google') { $headers['x-goog-api-key'] = $key; }
        elseif ($provider === 'anthropic') { $headers['x-api-key'] = $key; $headers['anthropic-version'] = '2023-06-01'; }
        else { $headers['Authorization'] = 'Bearer ' . $key; }
        $args = ['method' => $body === null ? 'GET' : 'POST', 'headers' => $headers, 'timeout' => $timeout,
            'redirection' => 0, 'sslverify' => true, 'limit_response_size' => 24 * MB_IN_BYTES];
        if ($body !== null) { $args['body'] = wp_json_encode($body); }
        $result = wp_remote_request(self::HOSTS[$provider] . $path, $args);
        if (is_wp_error($result)) {
            throw new \RuntimeException('The provider could not be reached or timed out. The request may have been billed. Check provider usage before generating again.');
        }
        $code = wp_remote_retrieve_response_code($result);
        if ($code < 200 || $code >= 300) {
            $errors = [400 => 'The selected model or request options were rejected.', 401 => 'The API key is invalid.',
                403 => 'This API key does not have access.', 404 => 'The model or endpoint is unavailable. Update the model ID in Settings.',
                429 => 'Provider quota or rate limit reached. Check billing and limits.'];
            throw new \RuntimeException(($errors[$code] ?? 'The provider returned an error. Try later after checking provider usage.') . ' HTTP ' . $code);
        }
        $json = json_decode(wp_remote_retrieve_body($result), true);
        if (!is_array($json)) { throw new \RuntimeException('The provider returned an invalid response.'); }
        return $json;
    }
    public static function test(string $provider): array {
        $response = self::request($provider, '/models');
        $models = [];
        foreach (($response['data'] ?? $response['models'] ?? []) as $model) {
            $id = $model['id'] ?? $model['name'] ?? '';
            if ($id) { $models[] = preg_replace('#^models/#', '', $id); }
        }
        return ['message' => 'Connection successful. Model access must also be verified when generating.', 'models' => array_slice($models, 0, 200)];
    }
    public static function text(string $provider, string $system, string $prompt): string {
        $model = Settings::model($provider);
        if (!$model) { throw new \InvalidArgumentException('Choose a text model in Settings.'); }
        $start = microtime(true);
        if ($provider === 'google') {
            $response = self::request($provider, '/models/' . rawurlencode($model) . ':generateContent', [
                'systemInstruction' => ['parts' => [['text' => $system]]],
                'contents' => [['role' => 'user', 'parts' => [['text' => $prompt]]]],
                'generationConfig' => ['maxOutputTokens' => 8192]]);
            $text = '';
            foreach ($response['candidates'][0]['content']['parts'] ?? [] as $part) { if (empty($part['thought'])) { $text .= $part['text'] ?? ''; } }
        } elseif ($provider === 'anthropic') {
            $response = self::request($provider, '/messages', ['model' => $model, 'max_tokens' => 4096, 'system' => $system,
                'messages' => [['role' => 'user', 'content' => $prompt]]]);
            $text = '';
            foreach ($response['content'] ?? [] as $part) { if (($part['type'] ?? '') === 'text') { $text .= $part['text']; } }
        } elseif (in_array($provider, ['openai', 'xai'], true)) {
            $response = self::request($provider, '/responses', ['model' => $model, 'store' => false,
                'instructions' => $system, 'input' => $prompt, 'max_output_tokens' => 8192]);
            $text = '';
            foreach ($response['output'] ?? [] as $item) {
                foreach ($item['content'] ?? [] as $part) { if (($part['type'] ?? '') === 'output_text') { $text .= $part['text']; } }
            }
        } else {
            $response = self::request($provider, '/chat/completions', ['model' => $model, 'max_tokens' => 4096,
                'messages' => [['role' => 'system', 'content' => $system], ['role' => 'user', 'content' => $prompt]]]);
            $text = $response['choices'][0]['message']['content'] ?? '';
        }
        if (!is_string($text) || trim($text) === '') { throw new \RuntimeException('No text was returned. The request may have been blocked or exhausted its output limit.'); }
        self::record($provider, $model, 'text', $response['usage'] ?? $response['usageMetadata'] ?? [], $start);
        return trim($text);
    }
    public static function image(string $provider, string $prompt, string $ratio): array {
        if (empty(Settings::catalog()[$provider]['image'])) { throw new \InvalidArgumentException('This provider is not supported for images.'); }
        $model = Settings::model($provider, 'image');
        if (!$model) { throw new \InvalidArgumentException('Choose an image model in Settings.'); }
        $start = microtime(true);
        if ($provider === 'google') {
            $response = self::request($provider, '/models/' . rawurlencode($model) . ':generateContent', [
                'contents' => [['parts' => [['text' => $prompt]]]],
                'generationConfig' => ['responseModalities' => ['TEXT', 'IMAGE'], 'imageConfig' => ['aspectRatio' => $ratio]]], 120);
            $b64 = '';
            foreach ($response['candidates'][0]['content']['parts'] ?? [] as $part) {
                if (isset($part['inlineData']['data'])) { $b64 = $part['inlineData']['data']; break; }
            }
        } else {
            $body = ['model' => $model, 'prompt' => $prompt, 'n' => 1];
            if ($provider === 'xai') { $body['response_format'] = 'b64_json'; $body['aspect_ratio'] = $ratio; }
            else { $body['size'] = ['1:1' => '1024x1024', '3:2' => '1536x1024', '2:3' => '1024x1536'][$ratio]; }
            $response = self::request($provider, '/images/generations', $body, 120);
            $b64 = $response['data'][0]['b64_json'] ?? '';
        }
        $bytes = base64_decode($b64, true);
        $info = $bytes ? @getimagesizefromstring($bytes) : false;
        $types = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'];
        if (!$info || !isset($types[$info['mime']]) || strlen($bytes) > 16 * MB_IN_BYTES || $info[0] * $info[1] > 20000000) {
            throw new \RuntimeException('No supported image returned, or image exceeds the size limit.');
        }
        $upload = wp_upload_bits('casethemes-ai-' . wp_generate_uuid4() . '.' . $types[$info['mime']], null, $bytes);
        if ($upload['error']) { throw new \RuntimeException('Image could not be saved to uploads.'); }
        $id = wp_insert_attachment(['post_title' => 'AI image — ' . wp_trim_words($prompt, 9),
            'post_mime_type' => $info['mime'], 'post_status' => 'inherit', 'post_author' => get_current_user_id()], $upload['file'], 0, true);
        if (is_wp_error($id)) { wp_delete_file($upload['file']); throw new \RuntimeException('Could not create the image attachment.'); }
        require_once ABSPATH . 'wp-admin/includes/image.php';
        wp_update_attachment_metadata($id, wp_generate_attachment_metadata($id, $upload['file']));
        update_post_meta($id, '_ctai_generated', ['provider' => $provider, 'model' => $model]);
        self::record($provider, $model, 'image', $response['usage'] ?? [], $start);
        return ['id' => $id, 'url' => wp_get_attachment_url($id), 'edit_url' => get_edit_post_link($id, 'raw')];
    }
    private static function record(string $provider, string $model, string $type, array $usage, float $start): void {
        $log = (array) get_option('ctai_usage', []);
        array_unshift($log, ['time' => gmdate('c'), 'user' => get_current_user_id(), 'provider' => $provider,
            'model' => $model, 'type' => $type, 'seconds' => round(microtime(true) - $start, 1),
            'tokens' => (int) ($usage['total_tokens'] ?? $usage['totalTokenCount'] ?? (($usage['input_tokens'] ?? 0) + ($usage['output_tokens'] ?? 0)))]);
        update_option('ctai_usage', array_slice($log, 0, 100), false);
    }
}
