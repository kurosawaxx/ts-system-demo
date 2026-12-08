<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;

class Project extends Model
{
    use HasFactory, SoftDeletes;

    // 取引先はマスタ(clients)をIDで参照する。画面やインポートは従来どおり client_name で読み書きできるよう、
    // client_name を仮想属性として返す(一覧で毎行問い合わせないよう取引先は常に一緒に読み込む)。
    protected $with = ['client'];

    protected $appends = ['client_name'];

    protected $hidden = ['client'];

    protected $fillable = [
        'ts_project_code', 'ts_job_id', 'client_id', 'client_name', 'project_name',
        'account_director', 'sales_rep', 'ts_created_date',
        'currency', 'amount',
        'gross_profit_plan', 'gross_profit_actual', 'direct_outsourcing_cost_plan',
        'internal_hours_plan', 'internal_hours_input',
        'billing_confirmed', 'billing_pd_confirmed',
        'probability', 'billing_month', 'acceptance_month',
        'start_month', 'end_month', 'work_status', 'notes', 'ts_last_synced_at',
    ];

    protected function casts(): array
    {
        return [
            'client_id' => 'integer',
            'amount' => 'decimal:2',
            'gross_profit_plan' => 'decimal:2',
            'gross_profit_actual' => 'decimal:2',
            'direct_outsourcing_cost_plan' => 'decimal:2',
            'internal_hours_plan' => 'decimal:2',
            'internal_hours_input' => 'decimal:2',
            'billing_confirmed' => 'boolean',
            'billing_pd_confirmed' => 'boolean',
            'ts_created_date' => 'date',
            'billing_month' => 'date:Y-m',
            'acceptance_month' => 'date:Y-m',
            'start_month' => 'date',
            'end_month' => 'date',
            'ts_last_synced_at' => 'datetime',
        ];
    }

    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    /**
     * 取引先名。読むときはマスタの名前、書くときは名前からマスタを引いて(無ければ追加して) client_id に入れる。
     */
    protected function clientName(): Attribute
    {
        return Attribute::make(
            get: function (): ?string {
                if ($this->client_id === null) {
                    return null;
                }

                // client_id を書き換えた直後は読み込み済みの取引先が古いので、IDが一致するときだけ使う。
                $client = $this->relationLoaded('client') ? $this->client : null;

                return $client?->id === $this->client_id ? $client->name : Client::find($this->client_id)?->name;
            },
            set: fn (?string $value) => ['client_id' => Client::idForName($value)],
        );
    }

    public function users()
    {
        return $this->belongsToMany(User::class)->withTimestamps();
    }

    public function workHours()
    {
        return $this->hasMany(WorkHour::class);
    }

    public function workItems()
    {
        return $this->hasMany(ProjectWorkItem::class);
    }

    /**
     * 直接外注費(計画)を作業明細の計画額の合計で更新する。インポートと同じ計算にそろえるため、手入力では直接入力させない。
     */
    public function recalculateDirectOutsourcingCostPlan(): void
    {
        $this->direct_outsourcing_cost_plan = (float) $this->workItems()->sum('planned_cost');
        $this->save();
    }

    private static function costSubquery(): string
    {
        $hoursPerDay = (int) config('work.hours_per_day');

        // 単価は工数入力時点のスナップショット(wh.day_cost)を使う。単価改定で過去の原価が動かないようにするため。
        // hours * 1.0 としているのは、SQLite だと decimal が整数として格納され hours / 8 が整数除算になるため
        // (例: 4h が 0 になる)。attachTotalPlannedHours と同じ対処。
        // 入力時点で単価が未設定だった行は NULL なので、現在の users.day_cost にフォールバックする。
        return "(SELECT COALESCE(SUM(wh.hours * 1.0 / {$hoursPerDay} * COALESCE(wh.day_cost, u.day_cost)), 0)
                 FROM work_hours wh
                 JOIN users u ON u.id = wh.user_id
                 WHERE wh.project_id = projects.id)";
    }

    public function scopeWithProfitMetrics(Builder $query): Builder
    {
        $cost = self::costSubquery();

        return $query->selectRaw("projects.*,
            {$cost} AS total_cost,
            projects.amount - {$cost} AS gross_profit,
            CASE WHEN projects.amount > 0
                THEN ROUND((projects.amount - {$cost}) / projects.amount * 100, 2)
                ELSE 0 END AS margin");
    }

    public function loadProfitMetrics(): void
    {
        $amount = (float) $this->amount;
        $hoursPerDay = (int) config('work.hours_per_day');

        // costSubquery() と同じくスナップショット優先・現在値フォールバックで原価を出す。
        $cost = "COALESCE(SUM(wh.hours * 1.0 / {$hoursPerDay} * COALESCE(wh.day_cost, u.day_cost)), 0)";

        $metrics = DB::selectOne(
            "SELECT
                {$cost} AS total_cost,
                ? - {$cost} AS gross_profit,
                CASE WHEN ? > 0
                    THEN ROUND((? - {$cost}) / ? * 100, 2)
                    ELSE 0 END AS margin
            FROM work_hours wh
            JOIN users u ON u.id = wh.user_id
            WHERE wh.project_id = ?",
            [$amount, $amount, $amount, $amount, $this->id]
        );

        $this->setAttribute('total_cost', (float) $metrics->total_cost);
        $this->setAttribute('gross_profit', (float) $metrics->gross_profit);
        $this->setAttribute('margin', (float) $metrics->margin);
    }
}
