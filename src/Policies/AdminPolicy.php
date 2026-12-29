<?php

namespace ServerCreator\Policies;

use App\Policies\DefaultAdminPolicies;

final class AdminPolicy
{
    use DefaultAdminPolicies;

    protected string $modelName = 'serverCreator';
}
