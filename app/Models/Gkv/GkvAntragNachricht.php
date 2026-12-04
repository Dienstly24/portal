<?php

namespace App\Models\Gkv;

use App\Models\EmailMessage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GkvAntragNachricht extends Model
{
    protected $table = 'gkv_antrag_nachrichten';

    protected $fillable = ['antrag_id', 'richtung', 'email_message_id', 'an_email', 'betreff', 'inhalt', 'zuordnung', 'bearbeitet_von', 'status'];

    protected function casts(): array
    {
        return ['inhalt' => 'encrypted'];
    }

    /** @return BelongsTo<EmailMessage, $this> */
    public function email(): BelongsTo
    {
        return $this->belongsTo(EmailMessage::class, 'email_message_id');
    }

    /** @return BelongsTo<GkvAntrag, $this> */
    public function antrag(): BelongsTo
    {
        return $this->belongsTo(GkvAntrag::class, 'antrag_id');
    }
}
