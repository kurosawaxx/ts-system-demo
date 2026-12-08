<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Client extends Model
{
    protected $fillable = ['name'];

    public function projects()
    {
        return $this->hasMany(Project::class);
    }

    /**
     * 名前から取引先のIDを返す。マスタに無ければ追加する(インポートで未知の取引先が出てきた場合など)。
     * 前後の空白は除き、空なら NULL を返す。
     */
    public static function idForName(?string $name): ?int
    {
        $name = trim((string) $name);

        return $name === '' ? null : static::firstOrCreate(['name' => $name])->id;
    }
}
