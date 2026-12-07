<?php

namespace App\Notifications;

use App\Models\PatternReport;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PatternReportReviewed extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public PatternReport $report)
    {
        $this->onQueue('report-mail')->afterCommit();
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject(__('reports.reviewed'))
            ->line(__('reports.reviewed').' #'.$this->report->id.' · '.$this->report->title)
            ->line(__('reports.statuses.'.$this->report->status))
            ->line($this->report->decision)
            ->action(__('pattern_reports.heading'), route('profile.index').'#pattern-reports');
    }
}
