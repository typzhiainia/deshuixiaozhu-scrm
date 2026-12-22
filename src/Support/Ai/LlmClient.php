<?php

namespace App\Support\Ai;

/**
 * LLM 分析客户端（预留层）
 *
 * 默认 driver=none，只保留接口不实际外发。
 *   mock - 本地演示用，返回固定分析结果，便于先跑通流程
 *   http - OpenAI 兼容接口（endpoint/model/api_key 配置后生效）
 */
class LlmClient
{
    public static function analyze(string $transcript, array $context = []): array
    {
        $driver = (string) config('recordings.ai.llm.driver', 'none');

        if ($driver === 'mock') {
            return self::mock($transcript, $context);
        }

        if ($driver !== 'http') {
            throw new \RuntimeException('尚未配置 LLM 服务（recordings.ai.llm.driver）');
        }

        $endpoint = trim((string) config('recordings.ai.llm.endpoint', ''));
        if ($endpoint === '') {
            throw new \RuntimeException('LLM endpoint 未配置');
        }

        $payload = [
            'model'           => (string) config('recordings.ai.llm.model', ''),
            'temperature'     => 0.2,
            'response_format' => ['type' => 'json_object'],
            'messages'        => [
                ['role' => 'system', 'content' => self::systemPrompt()],
                ['role' => 'user',   'content' => self::userPrompt($transcript, $context)],
            ],
        ];

        $raw = self::post($endpoint, $payload);
        $content = $raw['choices'][0]['message']['content'] ?? $raw['content'] ?? $raw['analysis'] ?? null;
        if ($content === null) {
            throw new \RuntimeException('LLM 未返回分析结果');
        }

        $decoded = json_decode((string) $content, true);
        if (!is_array($decoded)) {
            throw new \RuntimeException('LLM 返回内容不是合法 JSON');
        }

        return self::normalize($decoded);
    }

    public static function isConfigured(): bool
    {
        $driver = (string) config('recordings.ai.llm.driver', 'none');
        if ($driver === 'mock') {
            return true;
        }
        return $driver === 'http' && trim((string) config('recordings.ai.llm.endpoint', '')) !== '';
    }

    private static function systemPrompt(): string
    {
        return <<<'TXT'
你是一名销售通话质量分析师。请根据通话转写文本输出 JSON，不要输出多余说明。
JSON 必须包含：summary、intent_level（A/B/C/D）、risk_points、next_action、sentiment、followup。
followup 包含 content、intent、next_follow_at、follow_type。
TXT;
    }

    private static function userPrompt(string $transcript, array $context): string
    {
        $meta = [
            'customer_name'    => $context['customer_name'] ?? '',
            'customer_company' => $context['customer_company'] ?? '',
            'phone'            => $context['phone'] ?? '',
            'direction'        => $context['direction'] ?? 'outbound',
            'duration'         => $context['duration'] ?? 0,
        ];

        return "通话信息：\n" . json_encode($meta, JSON_UNESCAPED_UNICODE)
            . "\n\n通话转写文本：\n" . $transcript;
    }

    private static function mock(string $transcript, array $context): array
    {
        $name = (string) ($context['customer_name'] ?? '客户');
        $tail = mb_strlen($transcript, 'UTF-8') > 30 ? mb_substr($transcript, 0, 30, 'UTF-8') . '…' : $transcript;

        return self::normalize([
            'summary'       => $name . '：' . ($tail ?: '通话内容偏短，需人工确认'),
            'intent_level'  => 'B',
            'risk_points'   => ['意向暂不明确，需继续确认'],
            'next_action'   => '跟进确认客户具体需求与预算',
            'sentiment'     => 'neutral',
            'followup'      => [
                'content'        => 'AI 分析：' . ($tail ?: '通话内容偏短，需人工确认') . '，建议继续跟进确认需求。',
                'intent'         => 'B',
                'next_follow_at' => date('Y-m-d H:i:s', strtotime('+1 day 10:00')),
                'follow_type'    => '电话',
            ],
        ]);
    }

    private static function normalize(array $data): array
    {
        $intents = array_keys(config('business.intents', []));
        $intent = strtoupper(trim((string) ($data['intent_level'] ?? ($data['intent'] ?? ''))));
        $intent = in_array($intent, $intents, true) ? $intent : null;

        $sentiment = strtolower(trim((string) ($data['sentiment'] ?? 'neutral')));
        $sentiment = in_array($sentiment, ['positive', 'neutral', 'negative'], true) ? $sentiment : 'neutral';

        $risks = $data['risk_points'] ?? $data['risks'] ?? [];
        if (!is_array($risks)) {
            $risks = $risks !== '' ? [$risks] : [];
        }

        $follow = $data['followup'] ?? [];
        if (!is_array($follow)) {
            $follow = [];
        }

        return [
            'summary'       => trim((string) ($data['summary'] ?? '')),
            'intent_level'  => $intent,
            'risk_points'   => array_values(array_filter(array_map('strval', $risks))),
            'next_action'   => trim((string) ($data['next_action'] ?? '')),
            'sentiment'     => $sentiment,
            'followup'      => [
                'content'        => trim((string) ($follow['content'] ?? '')),
                'intent'         => trim((string) ($follow['intent'] ?? '')),
                'next_follow_at' => trim((string) ($follow['next_follow_at'] ?? '')),
                'follow_type'    => trim((string) ($follow['follow_type'] ?? '')),
            ],
        ];
    }

    private static function post(string $endpoint, array $payload): array
    {
        $headers = ['Content-Type: application/json'];
        $apiKey = trim((string) config('recordings.ai.llm.api_key', ''));
        if ($apiKey !== '') {
            $headers[] = 'Authorization: Bearer ' . $apiKey;
        }

        $context = stream_context_create([
            'http' => [
                'method'  => 'POST',
                'header'  => implode("\r\n", $headers),
                'content' => json_encode($payload, JSON_UNESCAPED_UNICODE),
                'ignore_errors' => true,
                'timeout' => 30,
            ],
            'ssl' => [
                'verify_peer' => true,
                'verify_peer_name' => true,
            ],
        ]);

        $raw = @file_get_contents($endpoint, false, $context);
        if ($raw === false) {
            throw new \RuntimeException('请求 LLM 服务失败');
        }

        $decoded = json_decode((string) $raw, true);
        if (!is_array($decoded)) {
            throw new \RuntimeException('LLM 服务返回内容无法解析');
        }
        if (!empty($decoded['error'])) {
            throw new \RuntimeException('LLM 服务错误：' . (is_array($decoded['error']) ? ($decoded['error']['message'] ?? '未知错误') : (string) $decoded['error']));
        }

        return $decoded;
    }
}
