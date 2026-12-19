<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Mã OTP xác thực email dùng một lần có giới hạn thử và hạn sử dụng.
 */
class EmailOtp extends Model
{
    protected $table = 'email_otps';

    protected $fillable = [
        'email',
        'purpose',
        'otp_hash',
        'expires_at',
        'attempts',
        'max_attempts',
        'resend_count',
        'last_sent_at',
        'invalidated_at',
        'used_at',
    ];

    protected $hidden = ['otp_hash'];

    protected $casts = [
        'expires_at' => 'datetime',
        'last_sent_at' => 'datetime',
        'invalidated_at' => 'datetime',
        'used_at' => 'datetime',
    ];
}
