<?php

declare(strict_types=1);

namespace Fight\Harness\ProcessBirth;

use FFI;
use RuntimeException;
use Throwable;

const PROC_PIDTBSDINFO = 3;
const RUSAGE_INFO_V0 = 0;
const CLOCK_MONOTONIC_RAW = 4;

/**
 * Convert Mach ticks without overflowing the intermediate ticks-times-numerator product
 */
function nanoseconds(int $ticks, int $numerator, int $denominator): int
{
    return intdiv($ticks, $denominator) * $numerator
        + intdiv(($ticks % $denominator) * $numerator, $denominator);
}

/**
 * Read public macOS kernel lineage and birth data without controlling any process
 */
function lineage(int $pid, int $native): array
{
    if (PHP_OS_FAMILY !== 'Darwin' || PHP_INT_SIZE !== 8) {
        throw new RuntimeException('Native process birth unsupported');
    }

    // Match the public Darwin proc_bsdinfo and rusage_info_v0 layouts, including unused fields.
    $processLibrary = FFI::cdef(<<<'C'
        struct proc_bsdinfo {
            uint32_t flags, status, xstatus, pid, ppid;
            uint32_t uid, gid, ruid, rgid, svuid, svgid, reserved;
            char comm[16], name[32];
            uint32_t nfiles, pgid, pjobc, tdev, tpgid;
            int32_t nice;
            uint64_t seconds, microseconds;
        };
        struct rusage_info_v0 {
            uint8_t uuid[16];
            uint64_t user, system, idle, interrupts, pageins, wired, resident, footprint, start, exit;
        };
        int proc_pidinfo(int pid, int flavor, uint64_t arg, void *buffer, int size);
        int proc_pid_rusage(int pid, int flavor, void *buffer);
        C, '/usr/lib/libproc.dylib');
    $system = FFI::cdef(<<<'C'
        struct mach_timebase_info { uint32_t numer, denom; };
        int mach_timebase_info(struct mach_timebase_info *info);
        uint64_t mach_absolute_time(void);
        uint64_t clock_gettime_nsec_np(int clock_id);
        C, '/usr/lib/libSystem.B.dylib');

    $timebase = $system->new('struct mach_timebase_info');
    if ($system->mach_timebase_info(FFI::addr($timebase)) !== 0 || !$timebase->numer || !$timebase->denom) {
        throw new RuntimeException('Kernel clock unavailable');
    }
    $before = $system->clock_gettime_nsec_np(CLOCK_MONOTONIC_RAW);
    $absolute = nanoseconds($system->mach_absolute_time(), $timebase->numer, $timebase->denom);
    $after = $system->clock_gettime_nsec_np(CLOCK_MONOTONIC_RAW);
    if ($before <= 0 || $absolute < $before || $absolute > $after) {
        throw new RuntimeException('Kernel/raw clock domain mismatch');
    }

    $value = $processLibrary->new('struct proc_bsdinfo');
    $current = $processLibrary->new('struct proc_bsdinfo');
    $usage = $processLibrary->new('struct rusage_info_v0');
    $size = FFI::sizeof($value);
    if ($size !== 136 || FFI::sizeof($usage) !== 96) {
        throw new RuntimeException('Native process layout unavailable');
    }

    $result = [];
    for ($depth = 0; $depth < 32; $depth++) {
        if ($processLibrary->proc_pidinfo($pid, PROC_PIDTBSDINFO, 0, FFI::addr($value), $size) !== $size
            || $value->pid !== $pid || $value->microseconds >= 1_000_000
        ) {
            throw new RuntimeException('Process birth unavailable');
        }
        if ($processLibrary->proc_pid_rusage($pid, RUSAGE_INFO_V0, FFI::addr($usage)) !== 0 || $usage->start <= 0) {
            throw new RuntimeException('Monotonic process birth unavailable');
        }
        // Both kernel queries must describe the same still-live process.
        if ($processLibrary->proc_pidinfo($pid, PROC_PIDTBSDINFO, 0, FFI::addr($current), $size) !== $size
            || $current->pid !== $value->pid || $current->ppid !== $value->ppid
            || $current->seconds !== $value->seconds || $current->microseconds !== $value->microseconds
        ) {
            throw new RuntimeException('Process lifetime changed');
        }
        $result[] = [
            'pid' => $pid,
            'parent' => $value->ppid,
            'bornUs' => $value->seconds * 1_000_000 + $value->microseconds,
            'bornMonotonicMs' => intdiv(nanoseconds($usage->start, $timebase->numer, $timebase->denom), 1_000_000),
        ];
        if ($pid === $native && $depth > 0) {
            return $result;
        }
        if ($pid === $native || $value->ppid <= 1) {
            break;
        }
        $pid = $value->ppid;
    }
    throw new RuntimeException('Native lineage unavailable');
}

try {
    if ($argc !== 3) {
        exit(1);
    }
    foreach ([$argv[1], $argv[2]] as $argument) {
        if (!preg_match('/\A[0-9]+\z/', $argument) || (int) $argument < 1 || (int) $argument > 2_147_483_647) {
            exit(1);
        }
    }
    echo json_encode(lineage((int) $argv[1], (int) $argv[2]), JSON_THROW_ON_ERROR), "\n";
} catch (Throwable) {
    exit(1);
}
