<?php

namespace App\Modules\Webhooks\Http;

use App\Modules\Webhooks\ChangeWebhookArchive;
use App\Modules\Webhooks\RetryWebhook;
use App\Modules\Webhooks\WebhookEvent;
use App\Modules\Webhooks\WebhookStatus;
use App\Modules\Webhooks\WebhookTransmission;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Display and recover webhook processing for an authorized account.
 */
final class WebhookSupportController
{
    /**
     * Report counts and permissions for the active support account.
     */
    public function summary(string $account): JsonResponse
    {
        $counts = WebhookEvent::query()
            ->where('account', $account)
            ->whereNull('archived_at')
            ->select('status', DB::raw('count(*) as total'))
            ->toBase()
            ->groupBy('status')
            ->pluck('total', 'status');

        return response()->json([
            'counts' => [
                'pending' => (int) ($counts['pending'] ?? 0),
                'processed' => (int) ($counts['processed'] ?? 0),
                'failed' => (int) ($counts['failed'] ?? 0),
            ],
            'archived' => WebhookEvent::query()->where('account', $account)->whereNotNull('archived_at')->count(),
            'can_manage' => Gate::allows('manage-webhooks', $account),
            'can_retry' => Gate::allows('retry-webhooks', $account),
            'can_redeliver' => WebhookTransmission::enabled($account) && Gate::allows('redeliver-webhooks', $account),
            'can_archive' => Gate::allows('archive-webhooks', $account),
        ]);
    }

    /**
     * Find events using the upstream ID and processing status.
     */
    public function index(Request $request, string $account): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'event_id' => ['sometimes', 'string', 'max:80'],
            'archived' => ['sometimes', 'boolean'],
            'status' => ['sometimes', Rule::enum(WebhookStatus::class)],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);

        $events = WebhookEvent::query()->where('account', $account)
            ->when($request->boolean('archived'), fn ($query) => $query->whereNotNull('archived_at'), fn ($query) => $query->whereNull('archived_at'))
            ->when(isset($filters['event_id']), fn ($query) => $query->where('external_id', $filters['event_id']))
            ->when(isset($filters['status']), fn ($query) => $query->where('status', $filters['status']))
            ->latest('id')->paginate(20)->withQueryString();

        return WebhookEventResource::collection($events);
    }

    /**
     * Return a paginated delivery and processing timeline.
     */
    public function show(Request $request, string $account, int $event): JsonResponse
    {
        $request->validate([
            'page' => ['sometimes', 'integer', 'min:1'],
            'http_page' => ['sometimes', 'integer', 'min:1'],
        ]);
        $record = WebhookEvent::query()->where('account', $account)->findOrFail($event);
        $activity = DB::table('webhook_activity')->where('webhook_event_id', $record->id)
            ->latest('id')
            ->paginate(30, ['kind', 'outcome', 'generation', 'attempt', 'error_code', 'created_at']);

        return response()->json([
            'data' => new WebhookEventResource($record),
            'activity' => $activity,
            'http' => DB::table('webhook_http_log')->where('webhook_event_id', $record->id)
                ->latest('id')->paginate(10, [
                    'attempt_id', 'direction', 'method', 'address', 'generation', 'attempt', 'status',
                    'error_code', 'duration_ms', 'request_preview', 'response_preview', 'created_at',
                ], 'http_page'),
        ]);
    }

    /**
     * Queue one operator retry for an eligible failure.
     */
    public function retry(Request $request, string $account, int $event, RetryWebhook $retry): JsonResponse
    {
        abort_unless($retry->handle($account, $event, $request->user()->id), 409, 'Only failed events can be retried.');

        return response()->json(['status' => WebhookStatus::Pending->value], 202);
    }

    /**
     * Request a notification only for the generation seen by the operator.
     */
    public function redeliver(Request $request, string $account, int $event, WebhookTransmission $delivery): JsonResponse
    {
        $input = $request->validate(['generation' => ['required', 'integer', 'min:0']]);
        abort_unless($delivery->redeliver($account, $event, (int) $input['generation'], $request->user()->id), 409);

        return response()->json(['delivery_status' => 'pending'], 202);
    }

    /**
     * Hide settled events from the active view.
     */
    public function archive(Request $request, string $account, int $event, ChangeWebhookArchive $archive): JsonResponse
    {
        abort_unless($archive->handle($account, $event, $request->user()->id, true), 409);

        return response()->json(['archived' => true]);
    }

    /**
     * Reopen a record with its original payment and delivery history.
     */
    public function restore(Request $request, string $account, int $event, ChangeWebhookArchive $archive): JsonResponse
    {
        abort_unless($archive->handle($account, $event, $request->user()->id, false), 409);

        return response()->json(['archived' => false]);
    }
}
