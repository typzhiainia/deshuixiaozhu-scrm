<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\CallRecording;
use App\Models\Customer;
use App\Models\FollowUp;
use App\Models\User;
use App\Support\Acl;
use App\Support\Ai\LlmClient;
use App\Support\Auth;
use App\Support\Database;

/**
 * 通话录音：上传 / 关联客资 / AI 分析 / 自动生成跟进记录
 *
 * 设计要点：
 *  - App 只负责录音和上传，不直接接触 AI 服务，密钥与权限都留在服务端；
 *  - 分析失败不影响录音本身，状态会落到 failed / pending，便于重试；
 *  - 分析完成后如果配置了 auto_followup，会自动写入一条跟进记录。
 */
class RecordingService
{
    /** 上传录音时允许的最长时长上限（秒） */
    public const MAX_DURATION = 86400;

    /**
     * App 端上传录音
     *
     * @param array $file  $_FILES['file']
     * @param array $data  phone / call_time / direction / duration / customer_id / call_id / transcript / customer_name
     * @return array 录音记录
     */
    public static function upload(array $file, array $data): array
    {
        $callId = trim((string) ($data['call_id'] ?? ''));
        if ($callId !== '' && CallRecording::findByCallId($callId)) {
            throw new \RuntimeException('相同 call_id 的录音已存在，请勿重复上传');
        }

        $phone = self::cleanPhone($data['phone'] ?? '');
        $customerId = self::resolveCustomer($phone, $data);

        $stored = self::storeFile($file);
        $duration = min(self::MAX_DURATION, max(0, (int) ($data['duration'] ?? 0)));
        $direction = (string) ($data['direction'] ?? 'outbound');
        if (!in_array($direction, ['inbound', 'outbound'], true)) {
            $direction = 'outbound';
        }

        $callTime = CustomerService::normalizeDateTime($data['call_time'] ?? null) ?? now();

        $id = CallRecording::insert([
            'customer_id' => $customerId,
            'user_id'     => (int) Auth::id(),
            'call_id'     => $callId !== '' ? $callId : null,
            'phone'       => $phone !== '' ? $phone : null,
            'direction'   => $direction,
            'call_time'   => $callTime,
            'duration'    => $duration,
            'file_path'   => $stored,
            'file_size'   => (int) ($file['size'] ?? 0),
            'mime_type'   => (string) ($file['type'] ?? ''),
            'transcript'  => null,
            'analysis'    => null,
            'status'      => 'pending',
            'error'       => null,
            'followup_id' => null,
        ]);

        ActivityLog::operation(
            '录音管理',
            '上传录音',
            sprintf('上传通话录音 #%d（%s）', $id, $phone !== '' ? $phone : '未知号码'),
            'recording',
            $id
        );

        $transcript = trim((string) ($data['transcript'] ?? ''));
        if ($transcript !== '') {
            self::setTranscript($id, $transcript);
        } elseif (config('recordings.ai.auto_analyze', true)) {
            // 没有转写文本时先保留待分析状态，等 ASR / LLM 配置好或文本推送上来再处理
            self::markPending($id, '缺少录音转写文本，等待转写后分析');
        }

        return CallRecording::find($id) ?? [];
    }

    /**
     * 设置转写文本并尝试分析
     */
    public static function setTranscript(int $id, string $transcript): void
    {
        $transcript = trim($transcript);
        if ($transcript === '') {
            throw new \RuntimeException('转写文本不能为空');
        }

        $recording = CallRecording::find($id);
        if (!$recording) {
            throw new \RuntimeException('录音不存在');
        }

        CallRecording::updateById($id, [
            'transcript' => $transcript,
            'status'     => 'pending',
            'error'      => null,
        ]);

        if (config('recordings.ai.auto_analyze', true)) {
            try {
                self::process($id);
            } catch (\Throwable $e) {
                // 上传 / 推送转写文本不应因为分析失败而失败，状态已标记
            }
        }
    }

    /**
     * 触发 AI 分析；失败时录音状态置为 failed，并抛出异常供调用方提示
     */
    public static function process(int $id): array
    {
        $recording = CallRecording::find($id);
        if (!$recording) {
            throw new \RuntimeException('录音不存在');
        }

        $transcript = trim((string) $recording['transcript']);
        if ($transcript === '') {
            CallRecording::updateById($id, ['status' => 'pending', 'error' => '缺少录音转写文本']);
            throw new \RuntimeException('缺少录音转写文本');
        }

        if (!LlmClient::isConfigured()) {
            CallRecording::updateById($id, ['status' => 'pending', 'error' => '尚未配置 LLM 服务']);
            throw new \RuntimeException('尚未配置 LLM 服务');
        }

        $customer = $recording['customer_id'] ? Customer::find((int) $recording['customer_id']) : null;

        $claimed = Database::run(
            "UPDATE call_recordings SET status = 'processing', error = NULL WHERE id = ? AND status <> 'processing'",
            [$id]
        )->rowCount();
        if ($claimed === 0) {
            throw new \RuntimeException('该录音正在分析中，请勿重复提交');
        }

        try {
            $analysis = LlmClient::analyze($transcript, [
                'customer_name'    => $customer['name'] ?? '',
                'customer_company' => $customer['company'] ?? '',
                'phone'            => $recording['phone'] ?? ($customer['phone'] ?? ''),
                'direction'        => $recording['direction'],
                'duration'         => (int) $recording['duration'],
            ]);

            // 重新分析时沿用已生成的跟进记录，避免重复写入并重复累加跟进次数
            $followupId = !empty($recording['followup_id']) ? (int) $recording['followup_id'] : null;
            if ($followupId === null && config('recordings.ai.auto_followup', true)) {
                $followupId = self::createFollowUp($recording, $analysis);
            }

            // 质检关键词检测（零 LLM 依赖）
            $qc = self::runKeywordQc($transcript, $recording);
            if ($qc['sensitive_hits'] || $qc['intent_tags']) {
                $analysis['qc'] = $qc;
            }

            CallRecording::updateById($id, [
                'analysis'    => json_encode($analysis, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'status'      => 'completed',
                'error'       => null,
                'followup_id' => $followupId,
            ]);

            return $analysis;
        } catch (\Throwable $e) {
            CallRecording::updateById($id, [
                'status' => 'failed',
                'error'  => $e->getMessage(),
            ]);
            throw new \RuntimeException('AI 分析失败：' . $e->getMessage());
        }
    }

    /**
     * 判断当前登录人是否可查看该录音
     */
    public static function canView(array $recording): bool
    {
        $scope = Acl::scope();
        if ($scope === Acl::SCOPE_ALL) {
            return true;
        }
        if ((int) $recording['user_id'] === (int) Auth::id()) {
            return true;
        }
        if ($scope === Acl::SCOPE_DEPT) {
            $uploader = User::find((int) $recording['user_id']);
            $myDept   = (int) (Auth::user()['department_id'] ?? 0);
            return $uploader && $myDept > 0 && (int) ($uploader['department_id'] ?? 0) === $myDept;
        }
        return false;
    }

    /**
     * 是否可以推送转写文本 / 触发分析
     */
    public static function canAnalyze(array $recording): bool
    {
        if (!self::canView($recording)) {
            return false;
        }
        return Acl::can('recording.analyze') || (int) $recording['user_id'] === (int) Auth::id();
    }

    public static function absolutePath(string $relativePath): string
    {
        $dir = (string) config('recordings.storage_dir', BASE_PATH . '/storage/recordings');
        return rtrim($dir, '/') . '/' . ltrim($relativePath, '/');
    }

    /**
     * 以流式响应输出录音，支持 HTTP Range（浏览器 / App 拖动进度条）
     */
    public static function stream(array $recording): void
    {
        $path = self::absolutePath((string) $recording['file_path']);
        if (!is_file($path)) {
            abort(404, '录音文件不存在。');
        }

        $size = (int) filesize($path);
        $start = 0;
        $end = $size - 1;
        $isPartial = false;

        $rangeHeader = $_SERVER['HTTP_RANGE'] ?? '';
        if ($rangeHeader !== '' && preg_match('/bytes=(\d*)-(\d*)/', (string) $rangeHeader, $matches)) {
            if ($matches[1] !== '') {
                $start = (int) $matches[1];
                if ($matches[2] !== '') {
                    $end = min($end, (int) $matches[2]);
                }
            } elseif ($matches[2] !== '') {
                $start = max(0, $size - (int) $matches[2]);
            }
            $isPartial = true;
        }

        if ($start > $end || $end >= $size) {
            http_response_code(416);
            header('Content-Range: bytes */' . $size);
            exit;
        }

        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $mimeMap = [
            'm4a' => 'audio/mp4',
            'mp3' => 'audio/mpeg',
            'wav' => 'audio/wav',
            'amr' => 'audio/amr',
            'aac' => 'audio/aac',
            '3gp' => 'audio/3gpp',
        ];
        $mime = $mimeMap[$ext] ?? 'application/octet-stream';
        $length = $end - $start + 1;

        header('Content-Type: ' . $mime);
        header('X-Content-Type-Options: nosniff');
        header('Accept-Ranges: bytes');
        header('Content-Length: ' . $length);
        header('Content-Disposition: inline; filename="' . basename($path) . '"');
        if ($isPartial) {
            http_response_code(206);
            header('Content-Range: bytes ' . $start . '-' . $end . '/' . $size);
        }

        $fp = fopen($path, 'rb');
        if (!$fp) {
            abort(500, '录音文件读取失败。');
        }
        fseek($fp, $start);
        $remaining = $length;
        while ($remaining > 0 && !feof($fp)) {
            $chunk = fread($fp, min(8192, $remaining));
            if ($chunk === false || $chunk === '') {
                break;
            }
            echo $chunk;
            $remaining -= strlen($chunk);
        }
        fclose($fp);
        exit;
    }

    public static function delete(int $id): void
    {
        $recording = CallRecording::find($id);
        if (!$recording) {
            throw new \RuntimeException('录音不存在');
        }

        self::removeFile((string) $recording['file_path']);
        CallRecording::deleteById($id);
        ActivityLog::operation('录音管理', '删除录音', '删除通话录音 #' . $id, 'recording', $id);
    }

    // ------------------------------------------------------------------
    //  内部方法
    // ------------------------------------------------------------------

    private static function resolveCustomer(string $phone, array $data): ?int
    {
        $customerId = (int) ($data['customer_id'] ?? 0);
        if ($customerId > 0) {
            $customer = Customer::find($customerId);
            if (!$customer || !Acl::canAccessCustomer($customer)) {
                throw new \RuntimeException('指定的客资不存在或不在您的数据权限范围内');
            }
            return $customerId;
        }

        if ($phone !== '') {
            $customer = Database::one(
                'SELECT * FROM customers WHERE phone = ? ORDER BY id DESC LIMIT 1',
                [$phone]
            );
            if ($customer) {
                // 号码命中其他员工 / 其他部门的客资时不得自动关联，避免绕过数据范围写入跟进
                return Acl::canAccessCustomer($customer) ? (int) $customer['id'] : null;
            }
        }

        if (config('recordings.auto_create_customer', true) && self::isMobilePhone($phone) && Acl::can('customer.create')) {
            $name = trim((string) ($data['customer_name'] ?? ($data['name'] ?? '')));
            if ($name === '') {
                $name = '电话客户 ' . substr($phone, -4);
            }
            return CustomerService::create([
                'name'   => $name,
                'phone'  => $phone,
                'source' => '通话录音',
            ]);
        }

        return null;
    }

    private static function storeFile(array $file): string
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new \RuntimeException('录音文件上传失败');
        }

        $maxBytes = max(1, (int) config('recordings.max_mb', 100)) * 1024 * 1024;
        if ((int) ($file['size'] ?? 0) > $maxBytes) {
            throw new \RuntimeException('录音文件过大，单个文件不能超过 ' . (int) config('recordings.max_mb', 100) . 'MB');
        }

        $ext = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));
        $allowed = (array) config('recordings.allowed_ext', []);
        if ($ext === '' || !in_array($ext, $allowed, true)) {
            throw new \RuntimeException('不支持的录音格式，仅允许：' . implode(' / ', $allowed));
        }

        $dir = rtrim((string) config('recordings.storage_dir', BASE_PATH . '/storage/recordings'), '/');
        $targetDir = $dir . '/' . date('Y') . '/' . date('m');
        if (!is_dir($targetDir) && !@mkdir($targetDir, 0775, true)) {
            throw new \RuntimeException('录音存储目录创建失败');
        }

        $relative = date('Y') . '/' . date('m') . '/' . date('Ymd_His') . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
        $target = $dir . '/' . $relative;

        $tmp = (string) ($file['tmp_name'] ?? '');
        if ($tmp === '' || !is_file($tmp)) {
            throw new \RuntimeException('未收到有效录音文件');
        }

        $moved = @move_uploaded_file($tmp, $target) || @rename($tmp, $target) || @copy($tmp, $target);
        if (!$moved || !is_file($target)) {
            throw new \RuntimeException('录音文件保存失败');
        }

        return $relative;
    }

    private static function createFollowUp(array $recording, array $analysis): ?int
    {
        $customerId = (int) $recording['customer_id'];
        $customer = $customerId > 0 ? Customer::find($customerId) : null;
        if (!$customer) {
            return null;
        }

        $content = trim((string) ($analysis['followup']['content'] ?? ''));
        if ($content === '') {
            $parts = [];
            if (!empty($analysis['summary'])) {
                $parts[] = 'AI 分析：' . $analysis['summary'];
            }
            if (!empty($analysis['next_action'])) {
                $parts[] = '下一步：' . $analysis['next_action'];
            }
            $content = implode("\n", $parts);
        }
        if ($content === '') {
            return null;
        }

        $followAt = (string) $recording['call_time'];
        if (strtotime($followAt) === false) {
            $followAt = now();
        }

        $intent = trim((string) ($analysis['followup']['intent'] ?? ''));
        if ($intent === '' && !empty($analysis['intent_level'])) {
            $intent = (string) $analysis['intent_level'];
        }
        if (!array_key_exists($intent, (array) config('business.intents', []))) {
            $intent = '';
        }

        $followType = trim((string) ($analysis['followup']['follow_type'] ?? ''));
        if (!in_array($followType, (array) config('business.follow_types', []), true)) {
            $followType = '电话';
        }

        $nextFollowAt = CustomerService::normalizeDateTime($analysis['followup']['next_follow_at'] ?? null);

        $followId = FollowUp::insert([
            'customer_id'    => $customerId,
            'user_id'        => (int) $recording['user_id'],
            'follow_at'      => $followAt,
            'follow_type'    => $followType,
            'status_after'   => null,
            'intent'         => $intent !== '' ? $intent : null,
            'source'         => 'AI 录音分析',
            'content'        => $content,
            'next_follow_at' => $nextFollowAt,
        ]);

        // 旧录音自动生成跟进时，最近跟进时间只能前进不能倒退
        $prevLast = $customer['last_follow_at'] ?? null;
        $update = [
            'last_follow_at' => ($prevLast !== null && strcmp((string) $prevLast, $followAt) > 0) ? (string) $prevLast : $followAt,
            'follow_count'   => (int) $customer['follow_count'] + 1,
        ];
        if ($nextFollowAt !== null) {
            $update['next_follow_at'] = $nextFollowAt;
        }
        if ($intent !== '') {
            $update['intent'] = $intent;
        }
        Customer::updateById($customerId, $update);

        ActivityLog::customerLog($customerId, 'follow', [
            'reason' => 'AI 录音分析自动生成跟进记录',
        ]);
        ActivityLog::operation(
            '客户管理',
            'AI 录音分析',
            '录音 #' . (int) $recording['id'] . ' 分析后生成跟进记录 #' . $followId,
            'customer',
            $customerId
        );

        return $followId;
    }

    private static function markPending(int $id, string $message): void
    {
        CallRecording::updateById($id, ['status' => 'pending', 'error' => $message]);
    }

    private static function removeFile(string $relativePath): void
    {
        $dir = rtrim((string) config('recordings.storage_dir', BASE_PATH . '/storage/recordings'), '/');
        $path = realpath($dir . '/' . ltrim($relativePath, '/'));
        if ($path && str_starts_with($path, realpath($dir) . DIRECTORY_SEPARATOR)) {
            @unlink($path);
        }
    }

    private static function cleanPhone(string $phone): string
    {
        $phone = preg_replace('/[\s\-–—()]/', '', $phone) ?? '';
        $phone = trim($phone);
        // 与 Web / 导入保持一致：+86 / 86 前缀手机号规范为 11 位，避免匹配不到已有客资而重复建档
        if (preg_match('/^\+?86(1[3-9]\d{9})$/', $phone, $m)) {
            return $m[1];
        }
        return $phone;
    }

    private static function isMobilePhone(string $phone): bool
    {
        return (bool) preg_match('/^1[3-9]\d{9}$/', $phone);
    }

    /**
     * 录音转写关键词质检（零 LLM 依赖）：
     * - 命中敏感词：记录日志并推送群机器人预警
     * - 命中意向词：自动追加到关联客户标签
     *
     * @return array{sensitive_hits: array<int,string>, intent_tags: array<int,string>}
     */
    public static function runKeywordQc(string $transcript, array $recording): array
    {
        $split = static function (string $raw): array {
            $parts = preg_split('/[,，、;；\r\n]+/u', $raw) ?: [];
            $out = [];
            foreach ($parts as $p) {
                $p = trim($p);
                if ($p !== '' && !in_array($p, $out, true)) {
                    $out[] = $p;
                }
            }
            return $out;
        };

        $sensitiveWords = $split((string) config('business.qc_sensitive_words', ''));
        $intentWords    = $split((string) config('business.qc_intent_words', ''));

        $sensitiveHits = [];
        foreach ($sensitiveWords as $word) {
            if (mb_stripos($transcript, $word) !== false) {
                $sensitiveHits[] = $word;
            }
        }

        $intentHits = [];
        foreach ($intentWords as $word) {
            if (mb_stripos($transcript, $word) !== false) {
                $intentHits[] = $word;
            }
        }

        $recId = (int) ($recording['id'] ?? 0);
        if ($sensitiveHits) {
            $detail = '录音 #' . $recId . ' 命中敏感词：' . implode('、', $sensitiveHits);
            ActivityLog::operation('录音质检', '敏感词预警', $detail, 'recording', $recId ?: null);
            \App\Support\Notifier::send('录音敏感词预警', $detail . "\n号码：" . ($recording['phone'] ?? '—'));
        }

        if ($intentHits && !empty($recording['customer_id'])) {
            $cid = (int) $recording['customer_id'];
            $customer = Customer::find($cid);
            if ($customer) {
                $merged = Customer::normalizeTags(implode(',', array_merge(
                    Customer::tagList($customer['tags'] ?? null),
                    $intentHits
                )));
                if ($merged !== ($customer['tags'] ?? null)) {
                    Customer::updateById($cid, ['tags' => $merged]);
                }
            }
        }

        return [
            'sensitive_hits' => $sensitiveHits,
            'intent_tags'    => $intentHits,
        ];
    }
}
