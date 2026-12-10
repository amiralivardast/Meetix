<?php

namespace App\Support\Api;

enum ApiErrorCode: string
{
    case BAD_REQUEST = 'BAD_REQUEST';
    case VALIDATION_FAILED = 'VALIDATION_FAILED';
    case UNAUTHENTICATED = 'UNAUTHENTICATED';
    case FORBIDDEN = 'FORBIDDEN';
    case NOT_FOUND = 'NOT_FOUND';
    case EVENT_NOT_FOUND = 'EVENT_NOT_FOUND';
    case METHOD_NOT_ALLOWED = 'METHOD_NOT_ALLOWED';
    case CONFLICT = 'CONFLICT';
    case GONE = 'GONE';
    case BUSINESS_RULE_VIOLATION = 'BUSINESS_RULE_VIOLATION';
    case TOO_MANY_REQUESTS = 'TOO_MANY_REQUESTS';
    case INTERNAL_SERVER_ERROR = 'INTERNAL_SERVER_ERROR';
    case SERVICE_UNAVAILABLE = 'SERVICE_UNAVAILABLE';

    case INVALID_CREDENTIALS = 'INVALID_CREDENTIALS';
    case ACCOUNT_INACTIVE = 'ACCOUNT_INACTIVE';
    case CURRENT_PASSWORD_INVALID = 'CURRENT_PASSWORD_INVALID';
    case PASSWORD_RESET_LINK_INVALID = 'PASSWORD_RESET_LINK_INVALID';
    case EMAIL_VERIFICATION_LINK_INVALID = 'EMAIL_VERIFICATION_LINK_INVALID';
    case EMAIL_CHANGE_LINK_INVALID = 'EMAIL_CHANGE_LINK_INVALID';
    case PHONE_VERIFICATION_CODE_INVALID = 'PHONE_VERIFICATION_CODE_INVALID';
    case EMAIL_UNCHANGED = 'EMAIL_UNCHANGED';
    case EMAIL_ALREADY_IN_USE = 'EMAIL_ALREADY_IN_USE';
    case EMAIL_NO_LONGER_AVAILABLE = 'EMAIL_NO_LONGER_AVAILABLE';
    case PHONE_REQUIRED = 'PHONE_REQUIRED';
    case PHONE_ALREADY_VERIFIED = 'PHONE_ALREADY_VERIFIED';
    case PHONE_NOT_VERIFIABLE = 'PHONE_NOT_VERIFIABLE';
    case CONTACT_NOT_VERIFIED = 'CONTACT_NOT_VERIFIED';

    case EVENT_NOT_BOOKABLE = 'EVENT_NOT_BOOKABLE';
    case EVENT_NOT_EDITABLE = 'EVENT_NOT_EDITABLE';
    case EVENT_NOT_CANCELLABLE = 'EVENT_NOT_CANCELLABLE';
    case EVENT_ALREADY_HAS_PENDING_SUBMISSION = 'EVENT_ALREADY_HAS_PENDING_SUBMISSION';
    case PENDING_EVENT_SUBMISSION_NOT_FOUND = 'PENDING_EVENT_SUBMISSION_NOT_FOUND';
    case EVENT_CATEGORY_INACTIVE = 'EVENT_CATEGORY_INACTIVE';
    case EVENT_SUBMISSION_NOT_ACTIONABLE = 'EVENT_SUBMISSION_NOT_ACTIONABLE';
    case EVENT_SELF_APPROVAL_FORBIDDEN = 'EVENT_SELF_APPROVAL_FORBIDDEN';
    case EVENT_IMAGE_NOT_FOUND = 'EVENT_IMAGE_NOT_FOUND';
    case EVENT_IMAGE_LIMIT_EXCEEDED = 'EVENT_IMAGE_LIMIT_EXCEEDED';
    case EVENT_IMAGE_ORDER_INVALID = 'EVENT_IMAGE_ORDER_INVALID';
    case PENDING_SUBMISSION_MUST_BE_RESOLVED = 'PENDING_SUBMISSION_MUST_BE_RESOLVED';
    case DUPLICATE_SUBMISSION_IMAGES = 'DUPLICATE_SUBMISSION_IMAGES';
    case SUBMISSION_IMAGES_UNAVAILABLE = 'SUBMISSION_IMAGES_UNAVAILABLE';

    case PENDING_BOOKING_EXISTS = 'PENDING_BOOKING_EXISTS';
    case TICKET_TYPES_UNAVAILABLE = 'TICKET_TYPES_UNAVAILABLE';
    case TICKET_TYPE_NOT_ON_SALE = 'TICKET_TYPE_NOT_ON_SALE';
    case INSUFFICIENT_TICKET_INVENTORY = 'INSUFFICIENT_TICKET_INVENTORY';
    case BOOKING_AMOUNT_LIMIT_EXCEEDED = 'BOOKING_AMOUNT_LIMIT_EXCEEDED';
    case BOOKING_NOT_PAYABLE = 'BOOKING_NOT_PAYABLE';
    case BOOKING_NOT_CANCELLABLE = 'BOOKING_NOT_CANCELLABLE';
    case PAYMENT_NOT_COMPLETABLE = 'PAYMENT_NOT_COMPLETABLE';
    case BOOKING_NOT_CONFIRMED = 'BOOKING_NOT_CONFIRMED';
    case EVENT_NOT_AVAILABLE_FOR_TICKET_ISSUANCE = 'EVENT_NOT_AVAILABLE_FOR_TICKET_ISSUANCE';

    case TICKET_TYPE_CHANGES_NOT_ALLOWED = 'TICKET_TYPE_CHANGES_NOT_ALLOWED';
    case TICKET_CAPACITY_BELOW_RESERVED = 'TICKET_CAPACITY_BELOW_RESERVED';
    case TICKET_TYPE_HAS_BOOKINGS = 'TICKET_TYPE_HAS_BOOKINGS';
    case CATEGORY_IN_USE = 'CATEGORY_IN_USE';

    case ORGANIZER_REQUEST_ALREADY_PENDING = 'ORGANIZER_REQUEST_ALREADY_PENDING';
    case ORGANIZER_REQUEST_NOT_CANCELLABLE = 'ORGANIZER_REQUEST_NOT_CANCELLABLE';
    case ORGANIZER_REQUEST_ALREADY_REVIEWED = 'ORGANIZER_REQUEST_ALREADY_REVIEWED';
    case ORGANIZER_USER_NOT_ELIGIBLE = 'ORGANIZER_USER_NOT_ELIGIBLE';
    case ORGANIZER_REQUEST_CUSTOMER_ONLY = 'ORGANIZER_REQUEST_CUSTOMER_ONLY';
    case ORGANIZER_PHONE_NOT_VERIFIED = 'ORGANIZER_PHONE_NOT_VERIFIED';

    case USER_ACCESS_CHANGE_NOT_ALLOWED = 'USER_ACCESS_CHANGE_NOT_ALLOWED';
    case ADMIN_ACCOUNT_PROTECTED = 'ADMIN_ACCOUNT_PROTECTED';
    case PLATFORM_OWNER_REQUIRED = 'PLATFORM_OWNER_REQUIRED';
    case ADMIN_MUST_REMAIN_ACTIVE = 'ADMIN_MUST_REMAIN_ACTIVE';

    public function httpStatus(): int
    {
        return match ($this) {
            self::BAD_REQUEST => 400,
            self::UNAUTHENTICATED,
            self::INVALID_CREDENTIALS => 401,
            self::FORBIDDEN,
            self::ACCOUNT_INACTIVE,
            self::EVENT_SELF_APPROVAL_FORBIDDEN,
            self::ORGANIZER_REQUEST_CUSTOMER_ONLY,
            self::USER_ACCESS_CHANGE_NOT_ALLOWED,
            self::PLATFORM_OWNER_REQUIRED => 403,
            self::NOT_FOUND,
            self::EVENT_NOT_FOUND,
            self::PENDING_EVENT_SUBMISSION_NOT_FOUND,
            self::EVENT_IMAGE_NOT_FOUND => 404,
            self::METHOD_NOT_ALLOWED => 405,
            self::CONFLICT,
            self::EMAIL_UNCHANGED,
            self::EMAIL_ALREADY_IN_USE,
            self::EMAIL_NO_LONGER_AVAILABLE,
            self::PHONE_ALREADY_VERIFIED,
            self::PHONE_NOT_VERIFIABLE,
            self::CONTACT_NOT_VERIFIED,
            self::EVENT_NOT_BOOKABLE,
            self::EVENT_NOT_EDITABLE,
            self::EVENT_NOT_CANCELLABLE,
            self::EVENT_ALREADY_HAS_PENDING_SUBMISSION,
            self::EVENT_SUBMISSION_NOT_ACTIONABLE,
            self::PENDING_SUBMISSION_MUST_BE_RESOLVED,
            self::SUBMISSION_IMAGES_UNAVAILABLE,
            self::PENDING_BOOKING_EXISTS,
            self::TICKET_TYPES_UNAVAILABLE,
            self::TICKET_TYPE_NOT_ON_SALE,
            self::INSUFFICIENT_TICKET_INVENTORY,
            self::BOOKING_NOT_PAYABLE,
            self::BOOKING_NOT_CANCELLABLE,
            self::PAYMENT_NOT_COMPLETABLE,
            self::BOOKING_NOT_CONFIRMED,
            self::EVENT_NOT_AVAILABLE_FOR_TICKET_ISSUANCE,
            self::TICKET_TYPE_CHANGES_NOT_ALLOWED,
            self::TICKET_TYPE_HAS_BOOKINGS,
            self::CATEGORY_IN_USE,
            self::ORGANIZER_REQUEST_ALREADY_PENDING,
            self::ORGANIZER_REQUEST_NOT_CANCELLABLE,
            self::ORGANIZER_REQUEST_ALREADY_REVIEWED,
            self::ADMIN_ACCOUNT_PROTECTED => 409,
            self::GONE => 410,
            self::VALIDATION_FAILED,
            self::BUSINESS_RULE_VIOLATION,
            self::CURRENT_PASSWORD_INVALID,
            self::PASSWORD_RESET_LINK_INVALID,
            self::EMAIL_VERIFICATION_LINK_INVALID,
            self::EMAIL_CHANGE_LINK_INVALID,
            self::PHONE_VERIFICATION_CODE_INVALID,
            self::PHONE_REQUIRED,
            self::EVENT_CATEGORY_INACTIVE,
            self::EVENT_IMAGE_LIMIT_EXCEEDED,
            self::EVENT_IMAGE_ORDER_INVALID,
            self::DUPLICATE_SUBMISSION_IMAGES,
            self::BOOKING_AMOUNT_LIMIT_EXCEEDED,
            self::TICKET_CAPACITY_BELOW_RESERVED,
            self::ORGANIZER_USER_NOT_ELIGIBLE,
            self::ORGANIZER_PHONE_NOT_VERIFIED,
            self::ADMIN_MUST_REMAIN_ACTIVE => 422,
            self::TOO_MANY_REQUESTS => 429,
            self::INTERNAL_SERVER_ERROR => 500,
            self::SERVICE_UNAVAILABLE => 503,
        };
    }

    public function defaultMessage(): string
    {
        return match ($this) {
            self::BAD_REQUEST => 'The request is invalid.',
            self::VALIDATION_FAILED => 'The submitted data is invalid.',
            self::UNAUTHENTICATED => 'Unauthenticated.',
            self::FORBIDDEN => 'You are not allowed to perform this action.',
            self::NOT_FOUND => 'The requested resource was not found.',
            self::EVENT_NOT_FOUND => 'Event not found.',
            self::METHOD_NOT_ALLOWED => 'The HTTP method is not allowed for this endpoint.',
            self::CONFLICT => 'The request conflicts with the current resource state.',
            self::GONE => 'The requested resource is no longer available.',
            self::BUSINESS_RULE_VIOLATION => 'The requested operation cannot be completed.',
            self::TOO_MANY_REQUESTS => 'Too many requests.',
            self::INTERNAL_SERVER_ERROR => 'An unexpected error occurred.',
            self::SERVICE_UNAVAILABLE => 'The service is temporarily unavailable.',
            self::INVALID_CREDENTIALS => 'The provided credentials are incorrect.',
            self::ACCOUNT_INACTIVE => 'Your account is not active.',
            self::CURRENT_PASSWORD_INVALID => 'The current password is incorrect.',
            self::PASSWORD_RESET_LINK_INVALID => 'This password reset link is invalid or has expired.',
            self::EMAIL_VERIFICATION_LINK_INVALID => 'This email verification link is invalid.',
            self::EMAIL_CHANGE_LINK_INVALID => 'This email change link is invalid or has expired.',
            self::PHONE_VERIFICATION_CODE_INVALID => 'The verification code is invalid, expired, or has reached its attempt limit.',
            self::EMAIL_UNCHANGED => 'The new email must be different from your current email.',
            self::EMAIL_ALREADY_IN_USE => 'This email address is already in use.',
            self::EMAIL_NO_LONGER_AVAILABLE => 'This email address is no longer available.',
            self::PHONE_REQUIRED => 'Add a phone number before requesting verification.',
            self::PHONE_ALREADY_VERIFIED => 'This phone number is already verified.',
            self::PHONE_NOT_VERIFIABLE => 'This phone number cannot be verified.',
            self::CONTACT_NOT_VERIFIED => 'Verify your email address or phone number before purchasing tickets.',
            self::EVENT_NOT_BOOKABLE => 'This event is not available for booking.',
            self::EVENT_NOT_EDITABLE => 'This event cannot be edited in its current status.',
            self::EVENT_NOT_CANCELLABLE => 'This event cannot be cancelled in its current status.',
            self::EVENT_ALREADY_HAS_PENDING_SUBMISSION => 'This event already has a pending submission.',
            self::PENDING_EVENT_SUBMISSION_NOT_FOUND => 'No pending submission was found for this event.',
            self::EVENT_CATEGORY_INACTIVE => 'The selected event category is inactive.',
            self::EVENT_SUBMISSION_NOT_ACTIONABLE => 'This event submission can no longer be reviewed.',
            self::EVENT_SELF_APPROVAL_FORBIDDEN => 'You cannot approve your own event submission.',
            self::EVENT_IMAGE_NOT_FOUND => 'The requested event image was not found.',
            self::EVENT_IMAGE_LIMIT_EXCEEDED => 'The event image limit has been reached.',
            self::EVENT_IMAGE_ORDER_INVALID => 'The requested event image order is invalid.',
            self::PENDING_SUBMISSION_MUST_BE_RESOLVED => 'The pending event submission must be resolved first.',
            self::DUPLICATE_SUBMISSION_IMAGES => 'The same image cannot be included more than once in a submission.',
            self::SUBMISSION_IMAGES_UNAVAILABLE => 'One or more submitted images are unavailable.',
            self::PENDING_BOOKING_EXISTS => 'You already have a pending booking for this event.',
            self::TICKET_TYPES_UNAVAILABLE => 'One or more ticket types are unavailable for this event.',
            self::TICKET_TYPE_NOT_ON_SALE => 'This ticket type is not currently on sale.',
            self::INSUFFICIENT_TICKET_INVENTORY => 'There are not enough tickets available.',
            self::BOOKING_AMOUNT_LIMIT_EXCEEDED => 'The booking total exceeds the supported amount.',
            self::BOOKING_NOT_PAYABLE => 'This booking is no longer payable.',
            self::BOOKING_NOT_CANCELLABLE => 'This booking cannot be cancelled in its current status.',
            self::PAYMENT_NOT_COMPLETABLE => 'This payment cannot be completed.',
            self::BOOKING_NOT_CONFIRMED => 'Tickets can only be issued for a confirmed booking.',
            self::EVENT_NOT_AVAILABLE_FOR_TICKET_ISSUANCE => 'Tickets cannot be issued for an unavailable or ended event.',
            self::TICKET_TYPE_CHANGES_NOT_ALLOWED => 'Ticket types cannot be changed for cancelled or completed events.',
            self::TICKET_CAPACITY_BELOW_RESERVED => 'Capacity cannot be lower than the number of reserved tickets.',
            self::TICKET_TYPE_HAS_BOOKINGS => 'Cannot delete a ticket type that has bookings.',
            self::CATEGORY_IN_USE => 'Categories with associated events cannot be deleted.',
            self::ORGANIZER_REQUEST_ALREADY_PENDING => 'You already have a pending organizer request.',
            self::ORGANIZER_REQUEST_NOT_CANCELLABLE => 'This organizer request cannot be cancelled.',
            self::ORGANIZER_REQUEST_ALREADY_REVIEWED => 'This organizer request has already been reviewed.',
            self::ORGANIZER_USER_NOT_ELIGIBLE => 'This user is no longer eligible for organizer access.',
            self::ORGANIZER_REQUEST_CUSTOMER_ONLY => 'Only customers can request organizer access.',
            self::ORGANIZER_PHONE_NOT_VERIFIED => 'Verify your phone number before requesting organizer access.',
            self::USER_ACCESS_CHANGE_NOT_ALLOWED => 'You are not allowed to change this account.',
            self::ADMIN_ACCOUNT_PROTECTED => 'Administrator and platform owner accounts cannot be changed through user management.',
            self::PLATFORM_OWNER_REQUIRED => 'Only a platform owner can assign administrator access.',
            self::ADMIN_MUST_REMAIN_ACTIVE => 'An administrator account must remain active.',
        };
    }
}
