<?php

namespace App\Repositories\Contracts;

interface SessionRepositoryInterface
{
    public function deleteByUserId(int $userId): int;
}
