<?php

it('tells the update pop-up the database is up to date', function () {
    $this->postJson('/api/v1/update/database')->assertOk()
        ->assertJsonPath('data.ok', true)->assertJsonPath('data.applied', 0)->assertJsonPath('data.waiting', 0);
});
