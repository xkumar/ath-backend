<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\EmailLogs\EmailLogResource;
use App\Filament\Resources\FormSubmissions\FormSubmissionResource;
use App\Models\EmailLog;
use App\Models\FormSubmission;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class FormStats extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    protected function getStats(): array
    {
        $unread = FormSubmission::where('is_spam', false)->where('is_read', false)->count();
        $week = FormSubmission::where('is_spam', false)->where('created_at', '>=', now()->subDays(7))->count();
        $spam = FormSubmission::where('is_spam', true)->where('created_at', '>=', now()->subDays(30))->count();
        $failed = EmailLog::where('status', 'failed')->where('created_at', '>=', now()->subDays(7))->count();

        return [
            Stat::make('Unread entries', $unread)->description('Waiting for a reply')->color($unread ? 'warning' : 'success')->url(FormSubmissionResource::getUrl('index', ['activeTab' => 'unread'])),
            Stat::make('Entries this week', $week)->description('Last 7 days')->url(FormSubmissionResource::getUrl('index')),
            Stat::make('Spam stopped', $spam)->description('Last 30 days, never emailed')->color('gray')->url(FormSubmissionResource::getUrl('index', ['activeTab' => 'spam'])),
            Stat::make('Emails failed', $failed)->description('Last 7 days')->color($failed ? 'danger' : 'success')->url(EmailLogResource::getUrl('index')),
        ];
    }
}
