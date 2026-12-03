<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class KreditorSagsImportSetting extends Model
{
    protected $table = 'kreditor_sags_import_settings';

    protected $fillable = [
        'kreditor_id',
        'import_enabled',
    ];

    protected $casts = [
        'import_enabled' => 'boolean',
    ];

    // I KreditorSagsImportSetting (eller KreditorSagsImportering):
    public function kreditor()
    {
        return $this->belongsTo(Kreditorer::class, 'kreditor_id');
    }

    public static function isEnabledFor(int $kreditorId): bool
    {
        return (bool) static::query()
            ->where('kreditor_id', $kreditorId)
            ->value('import_enabled');
    }

    public static function setEnabled(int $kreditorId, bool $enabled): self
    {
        return static::query()->updateOrCreate(
            ['kreditor_id' => $kreditorId],
            ['import_enabled' => $enabled]
        );
    }
}