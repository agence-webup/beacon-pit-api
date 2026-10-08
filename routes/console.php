<?php

use App\Models\Alert;
use App\Models\AuditLog;
use App\Models\ConsumptionReading;
use App\Models\DisplayEvent;
use App\Models\DisplayHistory;
use App\Models\DisplaySnapshot;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('model:prune', ['--model' => [DisplayEvent::class, AuditLog::class, Alert::class, ConsumptionReading::class, DisplayHistory::class, DisplaySnapshot::class]])->daily();
