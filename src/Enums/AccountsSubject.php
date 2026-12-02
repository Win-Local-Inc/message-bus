<?php

namespace WinLocal\MessageBus\Enums;

use WinLocal\MessageBus\Contracts\SubjectEnum;

enum AccountsSubject: string implements SubjectEnum
{
    case UserUpdateRequested = 'accounts.user.update.requested';

    case UserUpdated = 'accounts.user.updated';

    case UserDeleted = 'accounts.user.deleted';

    case ApplicationRoleUpdated = 'accounts.application_role.updated';
}
