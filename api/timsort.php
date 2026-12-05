<?php
/* نسخة مطابقة لخوارزمية الترتيب في V8 (Array.prototype.sort = TimSort)
   حتى تخرج القوائم بالترتيب نفسه تماماً كما في Apps Script، حتى مع دوال مقارنة غير متسقة. */
final class V8Sort {
  private $a; private $cmp; private $minGallop = 7; private $runs = [];
  private function c($x, $y) { $r = ($this->cmp)($x, $y); if (is_bool($r)) $r = (int)$r; if ($r === null) $r = 0; if (is_float($r) && is_nan($r)) return 0; return $r; }
  static function sort(array &$arr, $cmp) {
    $s = new V8Sort; $s->a = array_values($arr); $s->cmp = $cmp; $n = count($s->a);
    if ($n >= 2) $s->run($n);
    $arr = $s->a;
  }
  private static function minRun($n) { $r = 0; while ($n >= 64) { $r |= $n & 1; $n >>= 1; } return $n + $r; }
  private function run($length) {
    $remaining = $length; $low = 0; $minRun = self::minRun($length);
    while ($remaining != 0) {
      $cur = $this->countAndMakeRun($low, $low + $remaining);
      if ($cur < $minRun) { $forced = min($minRun, $remaining); $this->binaryInsertionSort($low, $low + $cur, $low + $forced); $cur = $forced; }
      $this->runs[] = [$low, $cur];
      $this->mergeCollapse();
      $low += $cur; $remaining -= $cur;
    }
    $this->mergeForceCollapse();
  }
  private function binaryInsertionSort($low, $startArg, $high) {
    $start = $low == $startArg ? $startArg + 1 : $startArg;
    for (; $start < $high; ++$start) {
      $left = $low; $right = $start; $pivot = $this->a[$start];
      while ($left < $right) { $mid = $left + (($right - $left) >> 1); if ($this->c($pivot, $this->a[$mid]) < 0) $right = $mid; else $left = $mid + 1; }
      for ($p = $start; $p > $left; --$p) $this->a[$p] = $this->a[$p - 1];
      $this->a[$left] = $pivot;
    }
  }
  private function countAndMakeRun($lowArg, $high) {
    $low = $lowArg + 1;
    if ($low == $high) return 1;
    $runLength = 2;
    $elementLow = $this->a[$low]; $order = $this->c($elementLow, $this->a[$low - 1]);
    $desc = $order < 0; $previous = $elementLow;
    for ($idx = $low + 1; $idx < $high; ++$idx) {
      $current = $this->a[$idx]; $order = $this->c($current, $previous);
      if ($desc) { if ($order >= 0) break; } else { if ($order < 0) break; }
      $previous = $current; ++$runLength;
    }
    if ($desc) { $lo = $lowArg; $hi = $lowArg + $runLength - 1; while ($lo < $hi) { $t = $this->a[$lo]; $this->a[$lo++] = $this->a[$hi]; $this->a[$hi--] = $t; } }
    return $runLength;
  }
  private function inv($n) { if ($n < 2) return true; return $this->runs[$n - 2][1] > $this->runs[$n - 1][1] + $this->runs[$n][1]; }
  private function mergeCollapse() {
    while (count($this->runs) > 1) {
      $n = count($this->runs) - 2;
      if (!$this->inv($n + 1) || !$this->inv($n)) { if ($this->runs[$n - 1][1] < $this->runs[$n + 1][1]) --$n; $this->mergeAt($n); }
      elseif ($this->runs[$n][1] <= $this->runs[$n + 1][1]) $this->mergeAt($n);
      else break;
    }
  }
  private function mergeForceCollapse() {
    while (count($this->runs) > 1) {
      $n = count($this->runs) - 2;
      if ($n > 0 && $this->runs[$n - 1][1] < $this->runs[$n + 1][1]) --$n;
      $this->mergeAt($n);
    }
  }
  private function mergeAt($i) {
    [$baseA, $lengthA] = $this->runs[$i]; [$baseB, $lengthB] = $this->runs[$i + 1];
    $this->runs[$i] = [$baseA, $lengthA + $lengthB];
    array_splice($this->runs, $i + 1, 1);
    $k = $this->gallopRight($this->a, $this->a[$baseB], $baseA, $lengthA, 0);
    $baseA += $k; $lengthA -= $k;
    if ($lengthA == 0) return;
    $lengthB = $this->gallopLeft($this->a, $this->a[$baseA + $lengthA - 1], $baseB, $lengthB, $lengthB - 1);
    if ($lengthB == 0) return;
    if ($lengthA <= $lengthB) $this->mergeLow($baseA, $lengthA, $baseB, $lengthB);
    else $this->mergeHigh($baseA, $lengthA, $baseB, $lengthB);
  }
  private function gallopLeft(&$arr, $key, $base, $length, $hint) {
    $lastOfs = 0; $offset = 1;
    if ($this->c($arr[$base + $hint], $key) < 0) {
      $maxOfs = $length - $hint;
      while ($offset < $maxOfs) { if ($this->c($arr[$base + $hint + $offset], $key) >= 0) break; $lastOfs = $offset; $offset = ($offset << 1) + 1; if ($offset <= 0) $offset = $maxOfs; }
      if ($offset > $maxOfs) $offset = $maxOfs;
      $lastOfs += $hint; $offset += $hint;
    } else {
      $maxOfs = $hint + 1;
      while ($offset < $maxOfs) { if ($this->c($arr[$base + $hint - $offset], $key) < 0) break; $lastOfs = $offset; $offset = ($offset << 1) + 1; if ($offset <= 0) $offset = $maxOfs; }
      if ($offset > $maxOfs) $offset = $maxOfs;
      $tmp = $lastOfs; $lastOfs = $hint - $offset; $offset = $hint - $tmp;
    }
    $lastOfs++;
    while ($lastOfs < $offset) { $m = $lastOfs + (($offset - $lastOfs) >> 1); if ($this->c($arr[$base + $m], $key) < 0) $lastOfs = $m + 1; else $offset = $m; }
    return $offset;
  }
  private function gallopRight(&$arr, $key, $base, $length, $hint) {
    $lastOfs = 0; $offset = 1;
    if ($this->c($key, $arr[$base + $hint]) < 0) {
      $maxOfs = $hint + 1;
      while ($offset < $maxOfs) { if ($this->c($key, $arr[$base + $hint - $offset]) >= 0) break; $lastOfs = $offset; $offset = ($offset << 1) + 1; if ($offset <= 0) $offset = $maxOfs; }
      if ($offset > $maxOfs) $offset = $maxOfs;
      $tmp = $lastOfs; $lastOfs = $hint - $offset; $offset = $hint - $tmp;
    } else {
      $maxOfs = $length - $hint;
      while ($offset < $maxOfs) { if ($this->c($key, $arr[$base + $hint + $offset]) < 0) break; $lastOfs = $offset; $offset = ($offset << 1) + 1; if ($offset <= 0) $offset = $maxOfs; }
      if ($offset > $maxOfs) $offset = $maxOfs;
      $lastOfs += $hint; $offset += $hint;
    }
    $lastOfs++;
    while ($lastOfs < $offset) { $m = $lastOfs + (($offset - $lastOfs) >> 1); if ($this->c($key, $arr[$base + $m]) < 0) $offset = $m; else $lastOfs = $m + 1; }
    return $offset;
  }
  private function mergeLow($baseA, $lengthA, $baseB, $lengthB) {
    $a = &$this->a; $temp = array_slice($a, $baseA, $lengthA);
    $dest = $baseA; $ct = 0; $cb = $baseB;
    $a[$dest++] = $a[$cb++];
    $mode = '';
    if (--$lengthB == 0) $mode = 'S';
    elseif ($lengthA == 1) $mode = 'B';
    else {
      $minGallop = $this->minGallop;
      while (true) {
        $wa = 0; $wb = 0;
        while (true) {
          if ($this->c($a[$cb], $temp[$ct]) < 0) { $a[$dest++] = $a[$cb++]; ++$wb; --$lengthB; $wa = 0; if ($lengthB == 0) { $mode = 'S'; break 2; } if ($wb >= $minGallop) break; }
          else { $a[$dest++] = $temp[$ct++]; ++$wa; --$lengthA; $wb = 0; if ($lengthA == 1) { $mode = 'B'; break 2; } if ($wa >= $minGallop) break; }
        }
        ++$minGallop; $first = true;
        while ($wa >= 7 || $wb >= 7 || $first) {
          $first = false;
          $minGallop = max(1, $minGallop - 1); $this->minGallop = $minGallop;
          $wa = $this->gallopRight($temp, $a[$cb], $ct, $lengthA, 0);
          if ($wa > 0) { for ($i = 0; $i < $wa; $i++) $a[$dest + $i] = $temp[$ct + $i]; $dest += $wa; $ct += $wa; $lengthA -= $wa; if ($lengthA == 1) { $mode = 'B'; break 2; } if ($lengthA == 0) { $mode = 'S'; break 2; } }
          $a[$dest++] = $a[$cb++]; if (--$lengthB == 0) { $mode = 'S'; break 2; }
          $wb = $this->gallopLeft($a, $temp[$ct], $cb, $lengthB, 0);
          if ($wb > 0) { for ($i = 0; $i < $wb; $i++) $a[$dest + $i] = $a[$cb + $i]; $dest += $wb; $cb += $wb; $lengthB -= $wb; if ($lengthB == 0) { $mode = 'S'; break 2; } }
          $a[$dest++] = $temp[$ct++]; if (--$lengthA == 1) { $mode = 'B'; break 2; }
        }
        ++$minGallop; $this->minGallop = $minGallop;
      }
    }
    if ($mode === 'S') { for ($i = 0; $i < $lengthA; $i++) $a[$dest + $i] = $temp[$ct + $i]; }
    else { for ($i = 0; $i < $lengthB; $i++) $a[$dest + $i] = $a[$cb + $i]; $a[$dest + $lengthB] = $temp[$ct]; }
  }
  private function mergeHigh($baseA, $lengthA, $baseB, $lengthB) {
    $a = &$this->a; $temp = array_slice($a, $baseB, $lengthB);
    $dest = $baseB + $lengthB - 1; $ct = $lengthB - 1; $ca = $baseA + $lengthA - 1;
    $a[$dest--] = $a[$ca--];
    $mode = '';
    if (--$lengthA == 0) $mode = 'S';
    elseif ($lengthB == 1) $mode = 'A';
    else {
      $minGallop = $this->minGallop;
      while (true) {
        $wa = 0; $wb = 0;
        while (true) {
          if ($this->c($temp[$ct], $a[$ca]) < 0) { $a[$dest--] = $a[$ca--]; ++$wa; --$lengthA; $wb = 0; if ($lengthA == 0) { $mode = 'S'; break 2; } if ($wa >= $minGallop) break; }
          else { $a[$dest--] = $temp[$ct--]; ++$wb; --$lengthB; $wa = 0; if ($lengthB == 1) { $mode = 'A'; break 2; } if ($wb >= $minGallop) break; }
        }
        ++$minGallop; $first = true;
        while ($wa >= 7 || $wb >= 7 || $first) {
          $first = false;
          $minGallop = max(1, $minGallop - 1); $this->minGallop = $minGallop;
          $k = $this->gallopRight($a, $temp[$ct], $baseA, $lengthA, $lengthA - 1);
          $wa = $lengthA - $k;
          if ($wa > 0) { $dest -= $wa; $ca -= $wa; for ($i = $wa - 1; $i >= 0; $i--) $a[$dest + 1 + $i] = $a[$ca + 1 + $i]; $lengthA -= $wa; if ($lengthA == 0) { $mode = 'S'; break 2; } }
          $a[$dest--] = $temp[$ct--]; if (--$lengthB == 1) { $mode = 'A'; break 2; }
          $k = $this->gallopLeft($temp, $a[$ca], 0, $lengthB, $lengthB - 1);
          $wb = $lengthB - $k;
          if ($wb > 0) { $dest -= $wb; $ct -= $wb; for ($i = 0; $i < $wb; $i++) $a[$dest + 1 + $i] = $temp[$ct + 1 + $i]; $lengthB -= $wb; if ($lengthB == 1) { $mode = 'A'; break 2; } if ($lengthB == 0) { $mode = 'S'; break 2; } }
          $a[$dest--] = $a[$ca--]; if (--$lengthA == 0) { $mode = 'S'; break 2; }
        }
        ++$minGallop; $this->minGallop = $minGallop;
      }
    }
    if ($mode === 'S') { for ($i = 0; $i < $lengthB; $i++) $a[$dest - ($lengthB - 1) + $i] = $temp[$i]; }
    else { $dest -= $lengthA; $ca -= $lengthA; for ($i = $lengthA - 1; $i >= 0; $i--) $a[$dest + 1 + $i] = $a[$ca + 1 + $i]; $a[$dest] = $temp[$ct]; }
  }
}
