<?php

namespace App\Services\Agent\Tools;

use RuntimeException;

/** Permintaan LLM ditolak. Pesannya dikirim balik supaya LLM bisa memperbaikinya. */
class ToolRejected extends RuntimeException {}
