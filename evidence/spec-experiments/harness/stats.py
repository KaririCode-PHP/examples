"""Statistics of the specification experiments (PROTOCOL.md §5 and §6), standard library only."""

from __future__ import annotations

import math
import random

SEED = 20261217
RESAMPLES = 10_000


def median(values: list[float]) -> float:
    ordered = sorted(values)
    count = len(ordered)
    if count == 0:
        raise ValueError("median of no values")
    middle = count // 2
    return ordered[middle] if count % 2 else (ordered[middle - 1] + ordered[middle]) / 2


def bootstrap_median(values: list[float], resamples: int = RESAMPLES, seed: int = SEED) -> tuple[float, float, float]:
    """The median and its 95% percentile bootstrap interval over the given values."""
    rng = random.Random(seed)
    count = len(values)
    medians = sorted(median([values[rng.randrange(count)] for _ in range(count)]) for _ in range(resamples))
    low = medians[int(0.025 * resamples)]
    high = medians[int(0.975 * resamples) - 1]
    return median(values), low, high


def coefficient_of_variation(values: list[float]) -> float:
    mean = sum(values) / len(values)
    variance = sum((value - mean) ** 2 for value in values) / (len(values) - 1)
    return math.sqrt(variance) / mean


def relative_range(values: list[float]) -> float:
    return (max(values) - min(values)) / min(values)


def wilson(successes: int, trials: int, z: float = 1.959963984540054) -> tuple[float, float, float]:
    """A proportion and its Wilson 95% interval."""
    if trials == 0:
        return 0.0, 0.0, 0.0
    proportion = successes / trials
    denominator = 1 + z * z / trials
    centre = (proportion + z * z / (2 * trials)) / denominator
    half = z * math.sqrt(proportion * (1 - proportion) / trials + z * z / (4 * trials * trials)) / denominator
    return proportion, max(0.0, centre - half), min(1.0, centre + half)


def exponent(smaller: float, larger: float) -> float:
    """The growth exponent of one doubling, e = log2(I(2n) / I(n)) (§13.3)."""
    return math.log2(larger / smaller)


def ranks(values: list[float]) -> list[float]:
    order = sorted(range(len(values)), key=lambda index: values[index])
    result = [0.0] * len(values)
    start = 0
    while start < len(order):
        end = start
        while end + 1 < len(order) and values[order[end + 1]] == values[order[start]]:
            end += 1
        average = (start + end) / 2 + 1
        for position in range(start, end + 1):
            result[order[position]] = average
        start = end + 1
    return result


def pearson(x: list[float], y: list[float]) -> float:
    count = len(x)
    mean_x = sum(x) / count
    mean_y = sum(y) / count
    covariance = sum((a - mean_x) * (b - mean_y) for a, b in zip(x, y))
    spread_x = math.sqrt(sum((a - mean_x) ** 2 for a in x))
    spread_y = math.sqrt(sum((b - mean_y) ** 2 for b in y))
    return covariance / (spread_x * spread_y)


def spearman(x: list[float], y: list[float]) -> float:
    return pearson(ranks(x), ranks(y))


def partial_spearman(x: list[float], y: list[float], control: list[float]) -> float:
    """Spearman's correlation of x and y with the control held fixed (Gil and Lalouche, 2017)."""
    rxy = spearman(x, y)
    rxz = spearman(x, control)
    ryz = spearman(y, control)
    return (rxy - rxz * ryz) / math.sqrt((1 - rxz**2) * (1 - ryz**2))
