<?php

declare(strict_types=1);

namespace Modules\Chat\Models;

use Illuminate\Database\Eloquent\Model;

/** The last message a person has read in a thread (never moves back). */
class Read extends Model
{
    protected $table = 'chat_reads';

    protected $guarded = ['*'];
}
