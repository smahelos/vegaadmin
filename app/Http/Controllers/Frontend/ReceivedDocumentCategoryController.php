<?php

declare(strict_types=1);

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;

/**
 * The page of the categories; the Livewire component checks the permission and runs the use cases.
 */
final class ReceivedDocumentCategoryController extends Controller
{
    public function index(): View
    {
        return view('frontend.received-document-categories.index');
    }
}
