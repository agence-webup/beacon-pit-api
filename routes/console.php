<?php

use App\Models\Alert;
use App\Models\AuditLog;
use App\Models\ConsumptionReading;
use App\Models\DisplayEvent;
use App\Models\DisplayFrame;
use App\Models\DisplayHistory;
use App\Models\DisplaySnapshot;
use App\Models\DomoticsSample;
use App\Models\Order;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('model:prune', ['--model' => [DisplayEvent::class, AuditLog::class, Alert::class, Order::class, ConsumptionReading::class, DomoticsSample::class, DisplayHistory::class, DisplaySnapshot::class]])->daily();

// The frames queued for the panels pile up at one per change: they are swept every hour.
Schedule::command('model:prune', ['--model' => [DisplayFrame::class]])->hourly();
