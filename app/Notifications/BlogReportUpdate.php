<?php

namespace App\Notifications;

use App\Models\BlogReport;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class BlogReportUpdate extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public BlogReport $report, public string $event)
    {
        $this->onQueue('report-mail')->afterCommit();
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $article = $this->report->scope === 'article';
        $status = __('blog.report_mail_'.$this->event);

        $mail = (new MailMessage)->subject($status)
            ->line(__('blog.report_scope_'.$this->report->scope).' · '.$this->report->subject)
            ->line($status);

        if (in_array($this->event, ['upheld', 'dismissed'], true) && $this->report->decision !== null) {
            $mail->line($this->report->decision);
        }

        if ($article && (int) $notifiable->id !== (int) $this->report->author_id) {
            return $mail;
        }

        $url = $article
            ? route('blog.reported.article', $this->report)
            : route('blog.author', encodeModelId($this->report->author_id));

        return $mail->action(__($article ? 'blog.open_reported_article' : 'blog.open_reported_blog'), $url);
    }
}
