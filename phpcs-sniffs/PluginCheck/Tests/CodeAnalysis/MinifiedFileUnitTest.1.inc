<?php
/**
 * Plugin Name: Minified
 */

function a($b){if(!$b){return 0;}return $b*2;}function c($d){$e=array();foreach($d as $f){$e[]=a($f);}return $e;}class G{private $h;public function __construct($i){$this->h=$i;}public function j(){return $this->h;}}$k=new G(5);echo $k->j();function l($m){if(!$m){return 0;}return $m*3;}function n($o){$p=array();foreach($o as $q){$p[]=l($q);}return $p;}class R{private $s;public function __construct($t){$this->s=$t;}public function u(){return $this->s;}}$v=new R(5);echo $v->u();
