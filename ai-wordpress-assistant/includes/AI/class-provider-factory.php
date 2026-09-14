<?php
namespace AIWP\AI; use AIWP\Core\Settings; defined('ABSPATH')||exit;
final class Provider_Factory { public static function create():Provider{$s=Settings::all();return 'openai_compatible'===$s['provider']?new OpenAI_Compatible_Provider():new Unconfigured_Provider('none');} }
