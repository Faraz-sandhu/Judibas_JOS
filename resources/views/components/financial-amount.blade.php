@props(['formatted'])
@php
 $text = (string) $formatted;
 $negative = false;
 if (preg_match('/([\x{2212}-]\s*|\()(\d[\d,]*(?:\.\d+)?)(\))?/u', $text, $matches, PREG_OFFSET_CAPTURE) && ($matches[1][0] !== '(' || !empty($matches[3][0]))) {
  $number = (float) str_replace(',', '', $matches[2][0]);
  $negative = $number > 0;
  $text = substr_replace($text, $negative ? '('.$matches[2][0].')' : $matches[2][0], $matches[0][1], strlen($matches[0][0]));
 }
@endphp
<span @if($negative) style="color:#bc2f35;print-color-adjust:exact;-webkit-print-color-adjust:exact" @endif>{{ $text }}</span>
