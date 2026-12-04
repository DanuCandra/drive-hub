<?php

namespace App\Jobs;

use App\ReportEmailSender;
use App\ScheduledAttendanceReport;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SendAttendanceReport implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 60;

    public int $uniqueFor = 900;

    public function __construct(public readonly int $deliveryId) {}

    public function uniqueId(): string
    {
        return (string) $this->deliveryId;
    }

    public function handle(ScheduledAttendanceReport $reports, ReportEmailSender $sender): void
    {
        $reports->deliver($this->deliveryId, $sender);
    }
}
