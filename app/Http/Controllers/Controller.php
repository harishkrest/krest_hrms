<?php

namespace App\Http\Controllers;

use App\Models\Company;

abstract class Controller
{
    protected function companyId(): int
    {
        return Company::current()->id;
    }
}
