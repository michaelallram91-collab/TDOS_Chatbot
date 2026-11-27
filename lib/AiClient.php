<?php
/**
 * AI-Client: Unterstützt DeepSeek (OpenAI-kompatibel), Mistral, FreeGPT (g4f) und Ollama.
 *
 * Wichtig für den Schulbetrieb:
 *  - Thinking/Reasoning wird beim Ollama-Provider deaktiviert.
 *  - reasoning_content und <think>-Blöcke werden beim Verarbeiten der Antwort
 *    verworfen, damit ein Modell die Lösung nicht im "Gedankengang" ausplaudert.
 */

class AiClient
{
    private array $config;

    public function __construct()
    {
        $this->config = loadConfig();
    }

    public function chat(array $messages, ?array $images = null): array
    {
        $provider = $this->config['provider'] ?? 'freegpt';

        switch ($provider) {
            case 'mistral':
                $result = $this->chatMistral($messages, $images);
                break;
            case 'deepseek':
                $result = $this->chatDeepSeek($messages, $images);
                break;
            case 'freegpt':
                $result = $this->chatFreeGpt($messages, $images);
                break;
            case 'ollama':
                $result = !empty($images)
                    ? $this->chatOllamaVision($messages, $images)
                    : $this->chatOllamaText($messages);
                break;
            default:
                $result = ['error' => 'Unbekannter AI-Provider: ' . $provider];
        }

        $result['provider'] = $provider;
        return $result;
    }

    private function chatOllamaText(array $messages): array
    {
        $cfg = $this->config['ollama_text'] ?? [];
        $base = rtrim($cfg['base_url'] ?? 'http://server1:11434', '/');
        $url = $base . '/v1/chat/completions';

        $body = [
            'model'       => $cfg['model'] ?? 'qwen2.5:7b',
            'messages'    => $messages,
            'temperature' => isset($cfg['temperature']) ? (float)$cfg['temperature'] : 0.3,
            'stream'      => false,
        ];

        // Thinking/Reasoning deaktivieren. Bei OpenAI-kompatiblen Servern
        // (vLLM, SGLang, llama-server mit Jinja, Ollama) greift dies über
        // chat_template_kwargs; zusätzlich werden Ollama-/Qwen-Flags gesetzt.
        $body['chat_template_kwargs'] = [
            'enable_thinking' => false,
            'thinking'        => false,
        ];
        $body['think'] = false;
        $body['enable_thinking'] = false;

        $headers = $this->ollamaHeaders($cfg);
        return $this->post($url, $body, $headers);
    }

    private function chatOllamaVision(array $messages, array $images): array
    {
        $cfg = $this->config['ollama_vision'] ?? [];
        $base = rtrim($cfg['base_url'] ?? 'http://server2:11434', '/');
        $url = $base . '/v1/chat/completions';

        $body = [
            'model'       => $cfg['model'] ?? 'llava',
            'messages'    => $messages,
            'temperature' => isset($cfg['temperature']) ? (float)$cfg['temperature'] : 0.2,
            'stream'      => false,
        ];

        $body = $this->withVisionContent($body, $images);

        // Thinking auch bei der Bild-KI deaktivieren (siehe chatOllamaText()).
        $body['chat_template_kwargs'] = [
            'enable_thinking' => false,
            'thinking'        => false,
        ];
        $body['think'] = false;
        $body['enable_thinking'] = false;

        $headers = $this->ollamaHeaders($cfg);
        return $this->post($url, $body, $headers);
    }

    private function ollamaHeaders(array $cfg): array
    {
        if (!empty($cfg['api_key'])) {
            return ['Authorization: Bearer ' . $cfg['api_key']];
        }
        return [];
    }

    private function chatMistral(array $messages, ?array $images = null): array
    {
        $cfg = $this->config['mistral'] ?? [];

        if (empty($cfg['api_key'])) {
            return ['error' => 'Mistral API-Key fehlt in der Konfiguration.'];
        }

        $useVision = !empty($images);

        $model = $useVision
            ? ($cfg['vision_model'] ?? $cfg['model'] ?? 'pixtral-12b-2409')
            : ($cfg['model'] ?? 'mistral-small-2603');

        $url = rtrim($cfg['base_url'] ?? 'https://api.mistral.ai/v1', '/') . '/chat/completions';

        $body = [
            'model'       => $model,
            'messages'    => $messages,
            'temperature' => isset($cfg['temperature']) ? (float)$cfg['temperature'] : 0.7,
            'stream'      => false,
        ];

        if ($useVision) {
            $body = $this->withVisionContent($body, $images);
        }

        $headers = [
            'Authorization: Bearer ' . $cfg['api_key'],
        ];

        return $this->post($url, $body, $headers);
    }

    private function chatFreeGpt(array $messages, ?array $images = null): array
    {
        $cfg = $this->config['freegpt'];
        $url = rtrim($cfg['base_url'], '/') . '/v1/chat/completions';

        $body = [
            'model'    => $cfg['model'] ?? 'gpt-4o-mini',
            'messages' => $messages,
            'temperature' => isset($cfg['temperature']) ? (float)$cfg['temperature'] : 0.7,
            'stream'   => false,
        ];

        if ($images && isset($images[0]['data'])) {
            $content = [
                ['type' => 'text', 'text' => end($messages)['content']],
                ['type' => 'image_url', 'image_url' => ['url' => 'data:' . $images[0]['mime'] . ';base64,' . $images[0]['data']]],
            ];
            $body['messages'][count($body['messages']) - 1]['content'] = $content;
        }

        return $this->post($url, $body, []);
    }

    private function chatDeepSeek(array $messages, ?array $images = null): array
    {
        $cfg = $this->config['deepseek'];
        $useVision = !empty($images);

        $model = $useVision
            ? ($cfg['vision_model'] ?? 'deepseek-vl')
            : ($cfg['model'] ?? 'deepseek-chat');

        $url = rtrim($cfg['base_url'], '/') . '/chat/completions';

        $body = [
            'model'       => $model,
            'messages'    => $messages,
            'temperature' => isset($cfg['temperature']) ? (float)$cfg['temperature'] : 0.7,
            'stream'      => false,
        ];

        if ($useVision) {
            $body = $this->withVisionContent($body, $images);
        }

        $headers = [
            'Authorization: Bearer ' . $cfg['api_key'],
        ];

        return $this->post($url, $body, $headers);
    }

    private function withVisionContent(array $body, array $images): array
    {
        $last = $body['messages'][count($body['messages']) - 1];
        $content = [['type' => 'text', 'text' => $last['content']]];

        foreach ($images as $img) {
            $content[] = [
                'type' => 'image_url',
                'image_url' => ['url' => 'data:' . $img['mime'] . ';base64,' . $img['data']],
            ];
        }

        $body['messages'][count($body['messages']) - 1]['content'] = $content;
        return $body;
    }

    private function post(string $url, array $body, array $headers = []): array
    {
        $start = microtime(true);

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode($body),
            CURLOPT_HTTPHEADER     => array_merge([
                'Content-Type: application/json',
            ], $headers),
            CURLOPT_TIMEOUT        => 120,
        ]);

        $response = curl_exec($ch);
        $err = curl_error($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $durationMs = (int)round((microtime(true) - $start) * 1000);
        $model = $body['model'] ?? '';

        if ($err) {
            return ['error' => 'Verbindungsfehler: ' . $err, 'model' => $model, 'duration_ms' => $durationMs];
        }

        $decoded = json_decode($response, true);

        if ($httpCode >= 400) {
            $msg = $decoded['error']['message'] ?? $decoded['message'] ?? ('HTTP ' . $httpCode);
            return ['error' => 'API-Fehler: ' . $msg, 'model' => $model, 'duration_ms' => $durationMs];
        }

        $message = $decoded['choices'][0]['message'] ?? [];

        $content = $message['content'] ?? null;

        if (is_array($content)) {
            $text = '';
            foreach ($content as $part) {
                if (isset($part['text'])) {
                    $text .= $part['text'];
                } elseif (is_string($part)) {
                    $text .= $part;
                }
            }
            $content = $text;
        }

        if ($content === null) {
            return ['error' => 'Leere Antwort vom Provider.', 'model' => $model, 'duration_ms' => $durationMs];
        }

        $content = $this->stripThinkingBlocks($content);

        $usage = $decoded['usage'] ?? null;

        return [
            'content'     => $content,
            'model'       => $decoded['model'] ?? $model,
            'usage'       => is_array($usage) ? $usage : null,
            'duration_ms' => $durationMs,
        ];
    }

    private function stripThinkingBlocks(string $text): string
    {
        $text = preg_replace('/<think[^>]*>.*?<\/think>/is', '', $text);
        $text = preg_replace('/<thinking[^>]*>.*?<\/thinking>/is', '', $text);
        $text = preg_replace('/<reasoning[^>]*>.*?<\/reasoning>/is', '', $text);

        $marker = "\xE4\xB8\xA8end\xE4\xB8\xA8of\xE4\xB8\xA8thinking\xE4\xB8\xA8";
        $pos = strpos($text, $marker);
        if ($pos !== false) {
            $text = substr($text, 0, $pos);
        }

        return trim($text);
    }
}