<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Ngoại lệ xung đột ghế khi giữ chỗ hoặc xác nhận đơn (GH02).
 */
class SeatConflictException extends RuntimeException
{
    /**
     * @param  string[]  $conflictSeats
     */
    public function __construct(public array $conflictSeats, string $message)
    {
        parent::__construct($message);
    }
}
