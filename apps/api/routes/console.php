<?php

use Illuminate\Support\Facades\Artisan;

Artisan::command('paydock:about', function (): void {
    $this->info('Paydock by DOS — Digital Origin Studios');
    $this->line('Standalone POS platform. Phase 1 foundation.');
})->purpose('Display Paydock product information');
