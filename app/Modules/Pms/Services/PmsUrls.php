<?php
namespace App\Modules\Pms\Services;
class PmsUrls {
 public static function workspace(array $parameters=[]):string {
  if(isset($parameters['screen'])){$parameters['section']=$parameters['screen'];unset($parameters['screen']);}
  $path='/pms';
  unset($parameters['workspace_company'],$parameters['workspace_group']);
  return url($path).($parameters?'?'.http_build_query($parameters):'');
 }
}
