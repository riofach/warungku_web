<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use Illuminate\View\View;

class InfoController extends Controller
{
    public function index(): View
    {
        $warungName     = Setting::getValue(Setting::KEY_WARUNG_NAME, 'WarungKu');
        $storeAddress   = Setting::getValue(Setting::KEY_STORE_ADDRESS);
        $whatsappNumber = Setting::getValue(Setting::KEY_WHATSAPP_NUMBER);

        return view('info.index', compact('warungName', 'storeAddress', 'whatsappNumber'));
    }
}
