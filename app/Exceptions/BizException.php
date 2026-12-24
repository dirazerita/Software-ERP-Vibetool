<?php

namespace App\Exceptions;

use RuntimeException;

/** Aturan bisnis yang tidak terpenuhi. Pesannya aman ditampilkan ke pengguna. */
class BizException extends RuntimeException {}
