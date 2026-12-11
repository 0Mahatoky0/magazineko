<?php

namespace App\Model;

use flight\ActiveRecord;

class User extends ActiveRecord
{
    public function __construct($databaseConnection)
    {
        parent::__construct($databaseConnection, 'user');
    }
}
