<?php
// The shortest walk past a list of places in one building, along the aisles and round the racks.
// Everything is in centimetres on the plan: x goes right, y goes down.

const WALK_GAP = 45;       // how close to a rack someone walks
const TURN_COST = 60;      // keeps the walk in straight lines
const ROUTE_WORK = 900000; // most crossings to look at before settling for a rougher order

// Where someone stands to reach a bay: in front of it, or in the middle of an open area
function standAt(array $area, $bay, array $racks, $width, $depth) {
    $w = (int) $area['Width'];
    $d = (int) $area['Depth'];
    $middle = [$area['PosX'] + $w / 2, $area['PosY'] + $d / 2];
    if ($area['Kind'] !== 'rack') {
        return $middle;
    }
    $facing = $area['Facing'];
    $side = $facing === 'E' || $facing === 'W';
    $along = (($bay - .5) / max(1, (int) $area['Bays']) - .5) * ($side ? $d : $w);
    // Bay 1 is on the left when you look at the front
    $front = fn($out) => match ($facing) {
        'E' => [$middle[0] + $out, $middle[1] - $along],
        'N' => [$middle[0] - $along, $middle[1] - $out],
        'W' => [$middle[0] - $out, $middle[1] + $along],
        default => [$middle[0] + $along, $middle[1] + $out],
    };
    $half = ($side ? $w : $d) / 2;
    foreach ([60, 40, 20, -60, -40, -20] as $gap) {   // a tight aisle, or only the back is free
        [$x, $y] = $front($gap > 0 ? $half + $gap : $gap - $half);
        if ($x >= 0 && $y >= 0 && $x <= $width && $y <= $depth && !array_filter($racks, fn($r) => insideRack($r, $x, $y))) {
            return [(int) round($x), (int) round($y)];
        }
    }
    return [(int) max(0, min($width, $front($half)[0])), (int) max(0, min($depth, $front($half)[1]))];
}

function insideRack(array $r, $x, $y) {
    return $x > $r['PosX'] && $y > $r['PosY'] && $x < $r['PosX'] + $r['Width'] && $y < $r['PosY'] + $r['Depth'];
}

// Where a walk starts and ends: the packing table or the dock, any open area, or the front of the building
function routeStart(array $areas, $width, $depth) {
    $open = array_values(array_filter($areas, fn($a) => $a['Kind'] === 'open'));
    usort($open, fn($a, $b) => routeRank($a) <=> routeRank($b));
    return $open ? standAt($open[0], 1, [], $width, $depth) : [intdiv($width, 2), max(0, $depth - WALK_GAP)];
}
function routeRank(array $area) {
    $name = $area['Name'] . ' ' . $area['ShortCode'];
    return preg_match('/pack/i', $name) ? 0 : (preg_match('/dock|door|ship/i', $name) ? 1 : 2);
}

// The crossings someone can walk along: a line beside every rack and through every place.
// Only these lines matter, so a big building with neat rows stays small.
function aisles(array $racks, $width, $depth, array $points) {
    $lines = function ($from, $size, $most, $axis) use ($racks, $points) {
        $all = [min(WALK_GAP, $most) => true, max(0, $most - WALK_GAP) => true];
        foreach ($racks as $r) {
            foreach ([$r[$from] - WALK_GAP, $r[$from] + $r[$size] + WALK_GAP] as $line) {
                if ($line >= 0 && $line <= $most) $all[(int) $line] = true;
            }
        }
        foreach ($points as $p) $all[(int) $p[$axis]] = true;
        $all = array_keys($all);
        sort($all);
        return $all;
    };
    $xs = $lines('PosX', 'Width', $width, 0);
    $ys = $lines('PosY', 'Depth', $depth, 1);
    // Steps that would go through a rack: across from column i to i+1 in row j, and down from row j to j+1
    $noAcross = $noDown = [];
    $rows = count($ys);
    foreach ($racks as $r) {
        [$x0, $x1, $y0, $y1] = [$r['PosX'], $r['PosX'] + $r['Width'], $r['PosY'], $r['PosY'] + $r['Depth']];
        foreach ($xs as $i => $x) {
            if ($x >= $x1) break;
            $crosses = isset($xs[$i + 1]) && $xs[$i + 1] > $x0;
            if (!$crosses && $x <= $x0) continue;
            foreach ($ys as $j => $y) {
                if ($y >= $y1) break;
                if ($crosses && $y > $y0) $noAcross[$i * $rows + $j] = true;
                if ($x > $x0 && isset($ys[$j + 1]) && $ys[$j + 1] > $y0) $noDown[$i * $rows + $j] = true;
            }
        }
    }
    return ['xs' => $xs, 'ys' => $ys, 'x' => array_flip($xs), 'y' => array_flip($ys), 'noAcross' => $noAcross, 'noDown' => $noDown];
}

// From one place to others: [key => [length, points]]. Stops looking once every place is reached.
function walks(array $grid, array $from, array $to) {
    $rows = count($grid['ys']);
    $cols = count($grid['xs']);
    $node = fn($p) => $grid['x'][(int) $p[0]] * $rows + $grid['y'][(int) $p[1]];
    $want = [];
    foreach ($to as $key => $p) $want[$node($p)][] = $key;
    $queue = new SplPriorityQueue();
    $start = $node($from);
    $best = [$start * 2 => 0, $start * 2 + 1 => 0];   // the last digit is the direction: 0 across, 1 down
    $back = $settled = $found = [];
    $queue->insert($start * 2, 0);
    $queue->insert($start * 2 + 1, 0);
    while ($want && !$queue->isEmpty()) {
        $state = $queue->extract();
        if (isset($settled[$state])) continue;
        $settled[$state] = true;
        $at = $state >> 1;
        $cost = $best[$state];
        if (isset($want[$at])) {
            $points = [];
            for ($s = $state; ; $s = $back[$s]) {
                $points[] = [$grid['xs'][intdiv($s >> 1, $rows)], $grid['ys'][($s >> 1) % $rows]];
                if (!isset($back[$s])) break;
            }
            foreach ($want[$at] as $key) $found[$key] = [$cost, corners(array_reverse($points))];
            unset($want[$at]);
        }
        $i = intdiv($at, $rows);
        $j = $at % $rows;
        $steps = [];
        if ($i + 1 < $cols && !isset($grid['noAcross'][$at])) $steps[] = [$at + $rows, 0, $grid['xs'][$i + 1] - $grid['xs'][$i]];
        if ($i > 0 && !isset($grid['noAcross'][$at - $rows])) $steps[] = [$at - $rows, 0, $grid['xs'][$i] - $grid['xs'][$i - 1]];
        if ($j + 1 < $rows && !isset($grid['noDown'][$at])) $steps[] = [$at + 1, 1, $grid['ys'][$j + 1] - $grid['ys'][$j]];
        if ($j > 0 && !isset($grid['noDown'][$at - 1])) $steps[] = [$at - 1, 1, $grid['ys'][$j] - $grid['ys'][$j - 1]];
        foreach ($steps as [$next, $way, $far]) {
            $to2 = $next * 2 + $way;
            $sum = $cost + $far + (($state & 1) !== $way ? TURN_COST : 0);
            if (!isset($settled[$to2]) && $sum < ($best[$to2] ?? PHP_INT_MAX)) {
                $best[$to2] = $sum;
                $back[$to2] = $state;
                $queue->insert($to2, -$sum);
            }
        }
    }
    foreach ($want as $keys) {   // walled in: go straight there
        foreach ($keys as $key) $found[$key] = [stepsBetween($from, $to[$key]) * 2, [$from, $to[$key]]];
    }
    return $found;
}

function stepsBetween(array $a, array $b) {
    return abs($a[0] - $b[0]) + abs($a[1] - $b[1]);
}

// Only the points where the walk turns
function corners(array $points) {
    $kept = [];
    foreach ($points as $p) {
        $n = count($kept);
        if ($n && $kept[$n - 1] === $p) continue;
        if ($n > 1 && (($kept[$n - 1][0] === $p[0] && $kept[$n - 2][0] === $p[0]) || ($kept[$n - 1][1] === $p[1] && $kept[$n - 2][1] === $p[1]))) array_pop($kept);
        $kept[] = $p;
    }
    return $kept;
}

// $stops is [key => [x, y]]. Returns the keys in walking order, the walk to each one, the walk
// to $end after the last, and the length of it all.
function walkRoute(array $racks, $width, $depth, array $start, array $end, array $stops) {
    $racks = array_values(array_filter($racks, fn($a) => $a['Kind'] === 'rack'));
    $places = [];   // shelves of one bay are one place
    foreach ($stops as $key => $p) $places[(int) $p[0] . ' ' . (int) $p[1]][] = $key;
    $points = array_map(fn($name) => array_map('intval', explode(' ', $name)), array_keys($places));
    $names  = array_keys($places);
    $start  = array_map('intval', $start);
    $end    = array_map('intval', $end);
    $all    = array_merge($points, [$start, $end]);
    $grid   = aisles($racks, (int) $width, (int) $depth, $all);
    $s = count($points);
    $e = $s + 1;
    $size = count($grid['xs']) * count($grid['ys']) * 2;

    // How far everything is from everything, by the aisles, or as the crow flies in a huge warehouse
    $far = [];
    $exact = $size * ($s + 1) <= ROUTE_WORK;
    foreach ($all as $i => $p) {
        $walks = $exact && $i !== $e ? walks($grid, $p, $all) : [];
        foreach ($all as $j => $q) $far[$i][$j] = $exact && $i !== $e ? $walks[$j][0] : stepsBetween($p, $q);
    }

    // Always on to the nearest, then untangle where the walk crosses itself
    $order = [];
    $left  = array_combine($k = range(0, $s - 1), $k);
    for ($at = $s; $left; $at = $next) {
        $next = null;
        foreach ($left as $j) if ($next === null || $far[$at][$j] < $far[$at][$next]) $next = $j;
        $order[] = $next;
        unset($left[$next]);
    }
    for ($round = 0, $better = $s > 1 && $s <= 150; $better && $round < 30; $round++) {
        $better = false;
        for ($i = 0; $i < $s - 1; $i++) {
            for ($j = $i + 1; $j < $s; $j++) {
                $before = $i ? $order[$i - 1] : $s;
                $after  = $j < $s - 1 ? $order[$j + 1] : $e;
                $now  = $far[$before][$order[$i]] + ($after === $e ? $far[$order[$j]][$e] : $far[$order[$j]][$after]);
                $then = $far[$before][$order[$j]] + ($after === $e ? $far[$order[$i]][$e] : $far[$order[$i]][$after]);
                if ($then < $now - 1) {
                    array_splice($order, $i, $j - $i + 1, array_reverse(array_slice($order, $i, $j - $i + 1)));
                    $better = true;
                }
            }
        }
    }

    // The walk itself. A long list in a huge warehouse would take too long, so there the later
    // walks are only guessed at; 'sure' is how many are real.
    $route = ['order' => [], 'legs' => [], 'back' => [], 'length' => 0, 'sure' => 0];
    $until = microtime(true) + 1;
    $walk = function ($p, $q) use ($grid, $until, &$route) {
        if (microtime(true) > $until) return corners([$p, [$q[0], $p[1]], $q]);
        $route['sure'] = count($route['legs']) + 1;
        return walks($grid, $p, ['to' => $q])['to'][1];
    };
    $at = $start;
    foreach ($order as $i) {
        foreach ($places[$names[$i]] as $first => $key) {
            $route['order'][] = $key;
            $route['legs'][]  = $first ? [] : $walk($at, $points[$i]);
        }
        $at = $points[$i];
    }
    $route['back'] = $walk($at, $end);
    foreach ([...$route['legs'], $route['back']] as $leg) {
        for ($i = 1; $i < count($leg); $i++) $route['length'] += stepsBetween($leg[$i - 1], $leg[$i]);
    }
    return $route;
}
