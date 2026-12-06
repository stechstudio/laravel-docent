<?php

use Illuminate\Support\Facades\File;

it('publishes only the inbox table for an existing install', function () {
    $before = File::glob(database_path('migrations/*.php'));

    $this->artisan('vendor:publish', ['--tag' => 'docent-contact-migrations'])->assertSuccessful();

    $added = array_values(array_diff(File::glob(database_path('migrations/*.php')), $before));

    try {
        expect($added)->toHaveCount(1)
            ->and($added[0])->toEndWith('_create_docent_contact_messages_table.php');
    } finally {
        File::delete($added);
    }
});
