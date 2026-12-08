<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Position extends Model
{
    protected $fillable = ['name'];

    public function workItems()
    {
        return $this->hasMany(ProjectWorkItem::class);
    }

    /**
     * 名前からポジションのIDを返す。マスタに無ければ追加する(インポートで未知のポジションが出てきた場合など)。
     * 前後の空白は除き、空なら NULL を返す。
     */
    public static function idForName(?string $name): ?int
    {
        $name = trim((string) $name);

        return $name === '' ? null : static::firstOrCreate(['name' => $name])->id;
    }
}
