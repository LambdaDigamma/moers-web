<?php

namespace Modules\Events\Http\Controllers\API;

use App\Http\Controllers\Controller;
use Illuminate\Http\Resources\Json\ResourceCollection;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Cache;
use Modules\Events\Models\Event;
use Modules\Management\Models\Organisation;

class OrganisationEventsController extends Controller
{
    public function index(Organisation $organisation): ResourceCollection
    {
        $page = Paginator::resolveCurrentPage();

        $events = Cache::remember("api.organisations.{$organisation->id}.events.index.page.{$page}", 2 * 60, function () use ($organisation, $page) {
            return Event::query()
                ->where('organisation_id', $organisation->id)
                ->where('parent_event_id', null)
                ->with(['place'])
                ->chronological()
                ->paginate(perPage: 500, page: $page);
        });

        return new ResourceCollection(resource: $events);
    }

    public function show(Organisation $organisation, Event $event)
    {
        return [
            'event' => $event,
        ];
    }
}
