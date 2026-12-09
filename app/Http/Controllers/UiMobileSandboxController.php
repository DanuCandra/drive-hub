<?php

namespace App\Http\Controllers;

use Illuminate\Contracts\View\View;

class UiMobileSandboxController extends Controller
{
    public function __invoke(): View
    {
        abort_unless(app()->environment(['local', 'testing']), 404);

        return view('ui-mobile');
    }
}
