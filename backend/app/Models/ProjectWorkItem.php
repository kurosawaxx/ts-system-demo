<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;

class ProjectWorkItem extends Model
{
    // ポジションはマスタ(positions)をIDで参照する。インポートは従来どおり position_name で書き込めるよう、
    // position_name を仮想属性として扱う。
    protected $with = ['position'];

    protected $appends = ['position_name'];

    protected $hidden = ['position'];

    protected $fillable = [
        'project_id', 'user_id', 'position_id', 'position_name', 'assignee_name', 'work_month', 'planned_cost', 'day_cost',
    ];

    protected function casts(): array
    {
        return [
            'position_id' => 'integer',
            'work_month'   => 'date:Y-m',
            'planned_cost' => 'decimal:2',
            // インポート時点の人日単価のスナップショット(金額→人日の換算に使う)。
            'day_cost' => 'decimal:2',
        ];
    }

    public function project()
    {
        return $this->belongsTo(Project::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function position()
    {
        return $this->belongsTo(Position::class);
    }

    /**
     * ポジション名。読むときはマスタの名前、書くときは名前からマスタを引いて(無ければ追加して) position_id に入れる。
     */
    protected function positionName(): Attribute
    {
        return Attribute::make(
            get: function (): ?string {
                if ($this->position_id === null) {
                    return null;
                }

                // position_id を書き換えた直後は読み込み済みのポジションが古いので、IDが一致するときだけ使う。
                $position = $this->relationLoaded('position') ? $this->position : null;

                return $position?->id === $this->position_id ? $position->name : Position::find($this->position_id)?->name;
            },
            set: fn (?string $value) => ['position_id' => Position::idForName($value)],
        );
    }
}
