<?php

namespace App\Controllers;

use App\Models\CallRecording;
use App\Services\RecordingService;
use App\Support\Acl;
use App\Support\Auth;

class RecordingController extends Controller
{
    private const FILTER_KEYS = [
        'keyword', 'customer_id', 'user_id', 'status', 'direction', 'date_from', 'date_to',
    ];

    public function index(): void
    {
        Acl::authorize('recording.view');

        $filters = $this->filters(self::FILTER_KEYS);
        $result = CallRecording::paginate($filters, $this->page(), $this->perPage());

        $this->view('recordings.index', [
            'title'        => '通话录音',
            'items'        => $result['items'],
            'total'        => $result['total'],
            'page'         => $result['page'],
            'pages'        => $result['pages'],
            'filters'      => $filters,
            'users'        => Acl::assignableUsers(),
            'statusCounts' => CallRecording::statusCounts($filters),
        ]);
    }

    public function show(string $id): void
    {
        Acl::authorize('recording.view');

        $recording = $this->findOrFail((int) $id);
        if (!RecordingService::canView($recording)) {
            abort(404, '录音不存在或不在您的数据范围内。');
        }

        $analysis = null;
        if (!empty($recording['analysis'])) {
            $decoded = json_decode((string) $recording['analysis'], true);
            $analysis = is_array($decoded) ? $decoded : null;
        }

        $this->view('recordings.show', [
            'title'     => '录音详情 #' . $recording['id'],
            'recording' => $recording,
            'analysis'  => $analysis,
            'canAnalyze'=> RecordingService::canAnalyze($recording),
            'canDelete' => Acl::can('recording.delete'),
        ]);
    }

    public function audio(string $id): void
    {
        Acl::authorize('recording.view');

        $recording = $this->findOrFail((int) $id);
        if (!RecordingService::canView($recording)) {
            abort(404, '录音不存在或不在您的数据范围内。');
        }

        RecordingService::stream($recording);
    }

    public function analyze(string $id): void
    {
        $recordingId = (int) $id;
        $recording = $this->findOrFail($recordingId);
        if (!RecordingService::canAnalyze($recording)) {
            abort(403, '您没有分析该录音的权限。');
        }

        $this->attempt(function () use ($recordingId) {
            RecordingService::process($recordingId);
        }, 'AI 分析完成', '/recordings/' . $recordingId);
    }

    public function destroy(string $id): void
    {
        Acl::authorize('recording.delete');
        $recordingId = (int) $id;
        $recording = $this->findOrFail($recordingId);
        if (!RecordingService::canView($recording)) {
            abort(404, '录音不存在或不在您的数据范围内。');
        }

        try {
            RecordingService::delete($recordingId);
            flash('success', '录音已删除');
        } catch (\RuntimeException $e) {
            flash('error', $e->getMessage());
        }

        redirect('/recordings');
    }

    private function findOrFail(int $id): array
    {
        $recording = CallRecording::findDetail($id);
        if (!$recording) {
            abort(404, '录音不存在。');
        }
        return $recording;
    }
}
