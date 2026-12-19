<?php

namespace App\Http\Controllers;

use App\Models\TrafficEvent;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class TrafficReviewController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(array_keys(TrafficEvent::STATUSES))],
            'source' => ['nullable', Rule::in(array_keys(TrafficEvent::SOURCES))],
            'type' => ['nullable', Rule::in(array_keys(TrafficEvent::TYPES))],
            'camera' => 'nullable|string|max:200', 'page' => 'nullable|integer|min:1',
        ], ['camera.max' => 'Mã camera không được vượt quá 200 ký tự.']);
        $query = TrafficEvent::query();
        foreach (['status' => 'status', 'source' => 'source_kind', 'type' => 'event_type', 'camera' => 'camera'] as $filter => $column) {
            if (filled($filters[$filter] ?? null)) {
                $query->where($column, $filters[$filter]);
            }
        }
        $events = $query->latest('created_at')->orderByDesc('id')->simplePaginate(20)->withQueryString();
        return view('operations.index', compact('events', 'filters'));
    }

    public function show(TrafficEvent $event)
    {
        $actions = $event->actions()->with('actor:id,name')->latest('id')->simplePaginate(30);
        $hasEvidence = Storage::disk('local')->exists($event->evidencePath());
        return view('operations.show', compact('event', 'actions', 'hasEvidence'));
    }

    public function evidence(TrafficEvent $event)
    {
        $disk = Storage::disk('local');
        abort_unless($disk->exists($event->evidencePath()), 404);
        return $disk->response($event->evidencePath(), 'minh-chung.jpg', [
            'Content-Type' => 'image/jpeg', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function review(Request $request, TrafficEvent $event)
    {
        if (is_string($request->input('note'))) {
            $request->merge(['note' => str_replace("\r\n", "\n", $request->input('note'))]);
        }
        $input = $request->validate([
            'status' => ['required', Rule::in(['confirmed', 'false_positive'])],
            'note' => 'required_if:status,false_positive|nullable|string|max:1000',
        ], [
            'note.required_if' => 'Cần ghi lý do khi đánh dấu báo nhầm.',
            'note.max' => 'Lý do hoặc nhận xét không được vượt quá 1.000 ký tự.',
        ]);
        $saved = DB::transaction(function () use ($request, $event, $input) {
            // Compare-and-set: a stale form cannot overwrite another operator's decision.
            if (! TrafficEvent::whereKey($event->id)->where('status', 'suspected')->update(['status' => $input['status']])) {
                return false;
            }
            $event->actions()->create(['actor_id' => $request->user()->id, 'from_status' => 'suspected',
                'to_status' => $input['status'], 'note' => $input['note'] ?? null]);
            return true;
        });
        if (! $saved) {
            return response()->view('operations.conflict', compact('event'), 409);
        }
        return redirect()->route('ops.show', $event)->with('success', 'Đã lưu kết quả xác minh.');
    }

    /** Admin only (route middleware can:admin): removes the event, its review log and its own evidence image. */
    public function destroy(TrafficEvent $event)
    {
        $path = $event->evidencePath();
        DB::transaction(function () use ($event) {
            $event->actions()->delete();
            $event->delete();
        });
        // Red-light clip runs and helmet runs keep one evidence folder per run, shared with other events or reports.
        if (in_array($event->event_type, ['traffic_accident', 'flood'], true) || str_starts_with($path, 'redlight-live/')) {
            Storage::disk('local')->delete($path);
        }
        return redirect()->route('ops.events')->with('success', 'Đã xóa hồ sơ '.$event->camera.'.');
    }

    public function note(Request $request, TrafficEvent $event)
    {
        if (is_string($request->input('note'))) {
            $request->merge(['note' => str_replace("\r\n", "\n", $request->input('note'))]);
        }
        $input = $request->validate(
            ['note' => 'required|string|max:1000'],
            [
                'note.required' => 'Ghi chú không được để trống.',
                'note.max' => 'Ghi chú không được vượt quá 1.000 ký tự.',
            ]
        );
        $event->actions()->create(['actor_id' => $request->user()->id, 'note' => $input['note']]);
        return redirect()->route('ops.show', $event)->with('success', 'Đã lưu ghi chú.');
    }
}
