<?php

namespace App\Http\Controllers;

use Illuminate\View\View;

class HomeController extends Controller
{
    public function exibir(): View
    {
        return view('home');
    }
}
