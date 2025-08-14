<?php

namespace App\Observers;

use Illuminate\Support\Facades\Log;

class UpdateChartObserver
{
    /**
     * invoked when model's create operation is completed
     * invoked in order to update chart
     */
    public function created()
    {
        $this->execute();
    }

    /**
     * invoked when model's update operation is completed
     * invoked in order to update chart
     */
    public function updated()
    {
        $this->execute();
    }

    /**
     * @return void
     */
    private function execute()
    {
        // AssetTriggerJob::dispatch();
        // Log::info('This job is executed');
    }
}
