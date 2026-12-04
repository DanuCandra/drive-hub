<?php

namespace App\Console\Commands;

use App\Jobs\SendAttendanceReport;
use App\ReportEmailSender;
use App\ScheduledAttendanceReport;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('drivehub:reports-monthly')]
#[Description('Prepare and queue the monthly attendance report when due')]
class DispatchMonthlyAttendanceReport extends Command
{
    public function handle(ScheduledAttendanceReport $reports, ReportEmailSender $sender): int
    {
        $reports->expireUnconfirmedDeliveries('monthly');
        if ($sender->configured()) {
            $reports->prepareDue('monthly');
            foreach ($reports->pendingIds('monthly') as $id) {
                SendAttendanceReport::dispatch((int) $id)->afterCommit();
            }
        }

        return self::SUCCESS;
    }
}
