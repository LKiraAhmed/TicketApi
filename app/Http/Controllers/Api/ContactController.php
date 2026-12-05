<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\FilterDirectoryRequest;
use App\Http\Resources\ContactResource;
use App\Models\Contact;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ContactController extends Controller
{
    public function index(FilterDirectoryRequest $request): AnonymousResourceCollection
    {
        $validated = $request->validated();
        $query = Contact::query()
            ->where('usertype', 'customer')
            ->latest('updated_at');

        if (! empty($validated['id'])) {
            $query->where('id', $validated['id']);
        }

        $updatedAfter = $validated['updated_after'] ?? $validated['time'] ?? null;
        if ($updatedAfter !== null) {
            $query->where('updated_at', '>', $updatedAfter);
        }

        return ContactResource::collection(
            $query->paginate((int) ($validated['per_page'] ?? 15))
        );
    }
}
