<?php

namespace portalium\storage\components;

use portalium\base\Event;
use portalium\storage\models\Storage;

/**
 * Module::EVENT_TOKEN_ACCESS: a request carries a token that is not a user's access token. Storage has no
 * rule of its own for such tokens; a listener that knows the token sets $recognized, and $granted when the
 * token may read $item. With $item null only recognition is asked (the API answers 401 otherwise).
 */
class TokenAccessEvent extends Event
{
    public ?string $token = null;

    public ?Storage $item = null;

    public bool $recognized = false;

    public bool $granted = false;
}
