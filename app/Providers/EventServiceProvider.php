<?php

namespace App\Providers;

use App\Events\v8\QrGeneratorEvent;
use App\Events\v8\ProductDataQueuedEvent;
use App\Listeners\ProcessProductDataQueuedEvent;
use App\Listeners\QrGeneratorListener;
use App\Models\Contract\Contract;
use App\Models\Item\ItemTechQr;
use App\Models\LocationType;
use App\Models\Message\Message;
use App\Models\Technology\ItemTech;
use App\Observers\LocationObserver;
use App\Observers\QrcodeRetriveObserver;
use App\Observers\UpdateChartObserver;
use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\Listeners\SendEmailVerificationNotification;
use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;

class EventServiceProvider extends ServiceProvider
{
    /**
     * The event listener mappings for the application.
     *
     * @var array
     */
    protected $listen = [
        Registered::class => [
            SendEmailVerificationNotification::class,
        ],
        QrGeneratorEvent::class=>[
            QrGeneratorListener::class
        ],
        ProductDataQueuedEvent::class=>[
            ProcessProductDataQueuedEvent::class
        ]
    ];

    /**
     * Register any events for your application.
     *
     * @return void
     */
    public function boot()
    {
        parent::boot();
        LocationType::observe(LocationObserver::class);
        ItemTech::observe(UpdateChartObserver::class);
        Contract::observe(UpdateChartObserver::class);
        Message::observe(UpdateChartObserver::class);
        ItemTechQr::observe(QrcodeRetriveObserver::class);
    }
}
