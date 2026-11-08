<?php

namespace App\Http\Controllers;

use App\Models\EmailNotificationLog;
use App\Services\EmailNotifier;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class EmailNotificationSendController extends Controller
{
    /**
     * Send one notification that is waiting or whose send failed.
     */
    public function one(EmailNotificationLog $emailNotificationLog, EmailNotifier $notifier): RedirectResponse
    {
        if ($emailNotificationLog->is_sent) {
            Inertia::flash('warning', __('flash.notification.already_sent', ['email' => $emailNotificationLog->receiver_email]));

            return back();
        }

        if ($notifier->send($emailNotificationLog)) {
            Inertia::flash('success', __('flash.notification.sent', ['email' => $emailNotificationLog->receiver_email]));
        } else {
            Inertia::flash('warning', __('flash.notification.send_failed', [
                'email' => $emailNotificationLog->receiver_email,
                'error' => $emailNotificationLog->error_message,
            ]));
        }

        return back();
    }

    /**
     * Send every notification that is waiting for the next batch.
     */
    public function pending(EmailNotifier $notifier): RedirectResponse
    {
        $sent = $notifier->sendPending();

        Inertia::flash('success', trans_choice('flash.notification.send_pending', $sent, ['count' => $sent]));

        return back();
    }

    /**
     * Send every notification whose send failed again.
     */
    public function failed(EmailNotifier $notifier): RedirectResponse
    {
        $sent = $notifier->resendFailed();

        Inertia::flash('success', trans_choice('flash.notification.resend_failed', $sent, ['count' => $sent]));

        return back();
    }
}
