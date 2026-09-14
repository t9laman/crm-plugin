<?php
namespace AIWP\Core;
defined('ABSPATH')||exit;
final class Fix_Registry { public function get(string $id):?array{return array('expired_transients'=>array('module'=>'performance','risk'=>'safe'),'image_alt'=>array('module'=>'image','risk'=>'safe'),'excerpt'=>array('module'=>'content','risk'=>'safe'))[$id]??null;} public function allowed(string $id,string $risk):bool{$f=$this->get($id);return $f&&$f['risk']===$risk;} }
