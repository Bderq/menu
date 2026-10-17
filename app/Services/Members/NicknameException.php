<?php

namespace App\Services\Members;

use RuntimeException;

/** A nickname was refused; the message is safe to show the guest. */
class NicknameException extends RuntimeException {}
