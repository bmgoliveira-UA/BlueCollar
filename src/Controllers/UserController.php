<?php

use APP\Repository\UserGateway;

class UserController {
    public function __construct(private UserGateway $gateway){}
}