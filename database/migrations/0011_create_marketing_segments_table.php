<?php

use WHMCS\Database\Capsule;

return [
    'up' => function () {
        if (!Capsule::schema()->hasTable('mod_loyalty_marketing_segments')) {
            Capsule::schema()->create('mod_loyalty_marketing_segments', function ($table) {
                $table->increments('id');
                $table->string('name', 255);
                $table->integer('admin_id')->unsigned();
                $table->text('filter_payload');
                $table->timestamp('created_at')->nullable();
                $table->timestamp('updated_at')->nullable();
            });
        }
    },
    'down' => function () {
        Capsule::schema()->dropIfExists('mod_loyalty_marketing_segments');
    }
];
