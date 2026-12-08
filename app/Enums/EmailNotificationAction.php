<?php

namespace App\Enums;

/**
 * The actions that create an email notification. The value is stored in the log and is the key of the
 * template in `lang/{language}/email_notifications.php`. How each action is sent is stored in
 * `App\Models\EmailNotificationActionSetting`.
 */
enum EmailNotificationAction: string
{
    case ImportGoogleSheet = 'import_google_sheet';
    case PlanEventChange = 'plan_event_change';
    case PlanAvailabilityRemoved = 'plan_availability_removed';
    case PlanMonthPublished = 'plan_month_published';
    case PlanAssignmentChange = 'plan_assignment_change';

    /**
     * The name of the action shown until an administrator renames it.
     */
    public function defaultLabel(): string
    {
        return __("enums.notification_action.{$this->value}");
    }

    /**
     * The permission a user needs to receive the notifications of the action until an administrator changes it.
     */
    public function defaultReceiverPermission(): Permission
    {
        return match ($this) {
            self::ImportGoogleSheet => Permission::ReceiveImportGoogleSheetNotification,
            self::PlanEventChange => Permission::ReceivePlanEventChangeNotification,
            self::PlanAvailabilityRemoved => Permission::ReceivePlanAvailabilityRemovedNotification,
            self::PlanMonthPublished => Permission::ReceivePlanMonthPublishedNotification,
            self::PlanAssignmentChange => Permission::ReceivePlanAssignmentChangeNotification,
        };
    }
}
