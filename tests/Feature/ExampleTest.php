<?php

it('redirects the root URL straight to the login screen', function () {
    $response = $this->get('/');

    $response->assertRedirect('/login');
});
