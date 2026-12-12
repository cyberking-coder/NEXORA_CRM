<?php

declare(strict_types=1);

namespace App\Modules\Crm\Http\Controllers;

use App\Modules\Crm\Http\Presenters\CrmPresenter;
use App\Modules\Crm\Models\Activity;
use App\Modules\Crm\Models\Contact;
use App\Modules\Crm\Models\Deal;
use App\Modules\Crm\Models\Lead;
use App\Modules\Crm\Models\Task;
use App\Modules\Crm\Support\Pipelines;
use App\Modules\Crm\Support\Records;
use App\Modules\Identity\Contracts\Members;
use App\Modules\Identity\Contracts\Viewer;
use App\Modules\Tenancy\Support\Tenancy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The home dashboard. The screen resolves its date range (today, 7 days, month, quarter,
 * custom) and sends the four instants; every figure respects the viewer's visibility.
 * Money received and invoices arrive with Finance (Phase 4) and are zero until then.
 */
final class DashboardController
{
    public function __construct(
        private readonly Records $records,
        private readonly CrmPresenter $present,
        private readonly Viewer $viewer,
        private readonly Members $members,
    ) {}

    public function show(Request $request): JsonResponse
    {
        $data = $request->validate([
            'start' => ['required', 'date'],
            'end' => ['required', 'date', 'after:start'],
            'prev_start' => ['required', 'date'],
            'prev_end' => ['required', 'date', 'after:prev_start'],
        ]);
        [$start, $end, $prevStart, $prevEnd] = array_map(static fn (string $k) => Carbon::parse($data[$k])->utc(), ['start', 'end', 'prev_start', 'prev_end']);
        if ($start->diffInDays($end) > 400) {
            throw ValidationException::withMessages(['start' => ['Choose a range of up to 400 days.']]);
        }

        $can = [
            'deals' => $this->viewer->can('deals.view'),
            'leads' => $this->viewer->can('leads.view'),
            'activities' => $this->viewer->can('activities.view'),
            'tasks' => $this->viewer->can('tasks.view'),
            'reports' => $this->viewer->can('reports.view'),
        ];

        // A section the viewer has no permission for is sent empty, never computed (D-085).
        $pipeline = Pipelines::default();
        $byStage = collect();
        $previousPipeline = 0.0;
        if ($can['deals']) {
            $byStage = $this->records->visible(Deal::class)->join('deal_stages', 'deal_stages.id', '=', 'deals.stage_id')
                ->where('deals.pipeline_id', $pipeline->id)->where('deal_stages.kind', 'open')
                ->groupBy('deals.stage_id')->select('deals.stage_id')->selectRaw('count(*) as n, coalesce(sum(deals.value), 0) as v')
                ->get()->keyBy('stage_id');
            // Open at the end of the previous period: created by then and not yet won or lost.
            $previousPipeline = (float) $this->records->visible(Deal::class)->where('deals.pipeline_id', $pipeline->id)
                ->where('deals.created_at', '<=', $prevEnd)
                ->where(fn ($q) => $q->where(fn ($q) => $q->whereNull('won_at')->whereNull('lost_at'))->orWhere('won_at', '>', $prevEnd)->orWhere('lost_at', '>', $prevEnd))
                ->sum('deals.value');
        }

        $empty = ['steps' => [], 'rate' => 0.0, 'top_source' => null];
        $funnel = $can['leads'] ? $this->funnel($start->copy()->subDays(60), $end) : $empty;
        $previousFunnel = $can['leads'] ? $this->funnel($prevStart->copy()->subDays(60), $prevEnd) : $empty;

        $recent = collect();
        if ($can['activities']) {
            $recent = $this->records->visibleActivities(Activity::query()->with(['contact', 'lead', 'deal']))
                ->whereIn('type', ['call', 'email', 'whatsapp', 'sms', 'note', 'meeting', 'stage'])
                ->orderByDesc('occurred_at')->orderByDesc('id')->limit(5)->get();
        }
        $tasks = $can['tasks']
            ? Task::query()->with(['contact', 'lead', 'deal'])->where('assignee_id', $this->viewer->id())->whereNull('done_at')->orderBy('due_at')->limit(5)->get()
            : collect();

        $this->present->prime(array_merge($recent->pluck('actor_id')->all(), $tasks->pluck('assignee_id')->all()));

        return new JsonResponse(['data' => [
            'finance_connected' => false,
            'revenue' => ['value' => '0.00', 'previous' => '0.00', 'spark' => []],
            'outstanding' => ['value' => '0.00', 'previous' => '0.00', 'overdue' => '0.00', 'spark' => []],
            'monthly' => [],
            'outstanding_invoices' => [],
            'sections' => $can,
            'pipeline' => $can['deals'] ? [
                'value' => CrmPresenter::money((float) $byStage->sum('v')),
                'previous' => CrmPresenter::money($previousPipeline),
                'active_deals' => (int) $byStage->sum('n'),
                'name' => $pipeline->name,
            ] : null,
            'conversion' => $can['leads'] ? ['value' => $funnel['rate'], 'previous' => $previousFunnel['rate']] : null,
            'stages' => ! $can['deals'] ? [] : $pipeline->stages->where('kind', 'open')->sortBy('position')->values()->map(fn ($s) => [
                'id' => $s->ulid,
                'key' => $s->key,
                'name' => $s->name,
                'count' => (int) ($byStage->get($s->id)?->getAttribute('n') ?? 0),
                'value' => CrmPresenter::money((float) ($byStage->get($s->id)?->getAttribute('v') ?? 0)),
            ]),
            'funnel' => $funnel['steps'],
            'top_source' => $funnel['top_source'],
            'recent_activity' => $recent->map(fn (Activity $a) => $this->present->activity($a))->values(),
            'upcoming_tasks' => $tasks->map(fn (Task $t) => $this->present->task($t))->values(),
            'team' => $can['reports'] && $can['deals'] ? $this->team() : [],
        ]]);
    }

    /**
     * Leads created in the window and how far they got (D-022 statuses). Won = converted and
     * their deal (or a deal of the contact they became) was won.
     *
     * @return array{steps: list<array{label: string, count: int}>, rate: float, top_source: array{source: string, won: int}|null}
     */
    private function funnel(Carbon $from, Carbon $to): array
    {
        $leads = $this->records->visible(Lead::class)->whereNull('merged_into_id')->whereBetween('leads.created_at', [$from, $to]);
        $row = (clone $leads)->selectRaw("count(*) as total,
                sum(case when status <> 'New' then 1 else 0 end) as contacted,
                sum(case when status in ('Qualified', 'Converted') then 1 else 0 end) as qualified")
            ->toBase()->first();
        $wonBySource = (clone $leads)->where('status', 'Converted')
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('deals')->whereNull('deals.deleted_at')->whereNotNull('deals.won_at')
                ->where(fn ($q) => $q->whereColumn('deals.lead_id', 'leads.id')->orWhereColumn('deals.contact_id', 'leads.converted_contact_id')))
            ->groupBy('source')->selectRaw('source, count(*) as n')->toBase()->get();
        $total = (int) ($row->total ?? 0);
        $won = (int) $wonBySource->sum('n');
        $top = $wonBySource->sortByDesc('n')->first();

        return [
            'steps' => [
                ['label' => 'Leads', 'count' => $total],
                ['label' => 'Contacted', 'count' => (int) ($row->contacted ?? 0)],
                ['label' => 'Qualified', 'count' => (int) ($row->qualified ?? 0)],
                ['label' => 'Won', 'count' => $won],
            ],
            'rate' => $total === 0 ? 0.0 : round($won / $total * 100, 1),
            'top_source' => $top === null ? null : ['source' => (string) $top->source, 'won' => (int) $top->n],
        ];
    }

    /**
     * Won this month against each member's monthly target (IST month).
     *
     * @return list<array{member: array{id: string, name: string}, target: string, won: string}>
     */
    private function team(): array
    {
        $month = now('Asia/Kolkata')->startOfMonth();
        $targets = DB::table('sales_targets')->where('tenant_id', app(Tenancy::class)->id())
            ->where('period_start', $month->toDateString())->where('amount', '>', 0)->pluck('amount', 'user_id');
        if ($targets->isEmpty()) {
            return [];
        }
        $won = Deal::query()->whereIn('owner_id', $targets->keys())->where('won_at', '>=', $month->copy()->utc())
            ->groupBy('owner_id')->selectRaw('owner_id, sum(value) as v')->pluck('v', 'owner_id');
        $people = $this->members->describe($targets->keys()->all());
        $out = [];
        foreach ($targets as $userId => $amount) {
            if (! isset($people[$userId])) {
                continue;
            }
            $out[] = [
                'member' => ['id' => $people[$userId]['id'], 'name' => $people[$userId]['name']],
                'target' => CrmPresenter::money($amount),
                'won' => CrmPresenter::money($won[$userId] ?? 0),
            ];
        }
        usort($out, static fn ($a, $b) => (float) $b['won'] <=> (float) $a['won']);

        return $out;
    }
}
