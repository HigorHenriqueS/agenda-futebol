<?php

namespace App\Http\Controllers;

use Illuminate\View\View;

class InicioController extends Controller
{
    public function exibir(): View
    {
        return view('home');
    }
}
