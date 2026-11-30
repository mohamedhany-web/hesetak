<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\ServicePackage;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SuggestedPackageController extends Controller
{
    public function index(Request $request): View
    {
        $packages = ServicePackage::storefrontCatalog(12);

        return view('student.suggested-packages.index', compact('packages'));
    }
}