<?php

test('visitors are sent directly to login', function () {
    $response = $this->get(route('home'));

    $response->assertRedirect(route('login'));
});
