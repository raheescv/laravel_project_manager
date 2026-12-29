<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;

class ApiClientController extends Controller
{
    public function index(): View
    {
        return view('settings.api-client.index');
    }
}
