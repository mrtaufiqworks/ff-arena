<?php

namespace App\Models;

use App\Enums\ReceiptStatus;
use App\Models\Concerns\UsesRandomUuid;
use Illuminate\Database\Eloquent\Model;

class PaymentReceipt extends Model
{
    use UsesRandomUuid;

    protected $fillable = [];

    protected $hidden = ['file_fp', 'active_file_key', 'transaction_ref_fp'];

    protected function casts(): array
    {
        return ['status' => ReceiptStatus::class, 'uploaded_at' => 'datetime', 'verified_at' => 'datetime', 'duplicate_ref_flag' => 'bool'];
    }

    public function team()
    {
        return $this->belongsTo(Team::class);
    }

    public function document()
    {
        return $this->belongsTo(PrivateDocument::class, 'document_id');
    }

    public function verifier()
    {
        return $this->belongsTo(User::class, 'verified_by');
    }
}
