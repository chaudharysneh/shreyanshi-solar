<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class DashboardDocument extends Model {
    protected $fillable=['user_id','customer_id','type','filename','fields','aadhaar_path'];
    protected $casts=['fields'=>'array'];
    protected $hidden=['aadhaar_path'];
    public static function hasCashReceipt(string $type, array $fields): bool
    {
        return $type === 'bank' && !empty($fields['receipt_date']) && round((float) ($fields['amount_received'] ?? 0), 2) > 0;
    }

    public function versions() { return $this->hasMany(DashboardDocumentVersion::class)->orderByDesc('version'); }
    public function customer() { return $this->belongsTo(Customer::class); }
}
