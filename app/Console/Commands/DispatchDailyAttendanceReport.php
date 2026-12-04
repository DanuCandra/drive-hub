<?php

namespace App\Console\Commands;

use App\Jobs\SendDailyAttendanceReport;
use App\ReportEmailSender;
use App\ScheduledAttendanceReport;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('drivehub:reports-daily')]
#[Description('Prepare and queue yesterday’s daily attendance report when due')]
class DispatchDailyAttendanceReport extends Command
{
    public function handle(ScheduledAttendanceReport $reports, ReportEmailSender $sender): int
    {
        $reports->expireUnconfirmedDeliveries();
        if ($sender->configured()) {
            $reports->prepareDue();
            foreach ($reports->pendingIds() as $id) {
                SendDailyAttendanceReport::dispatch((int) $id)->afterCommit();
            }
        }

        return self::SUCCESS;
    }
}
