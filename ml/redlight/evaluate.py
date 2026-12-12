"""Đánh giá mức sự kiện: so khớp sự kiện dự đoán với nhãn thật trong cửa sổ thời gian.

Giao thức (xem docs/EVALUATION.md): khớp 1-1 theo thời gian, cùng approach, |dt| <= tol (mặc định 1.0 s);
báo cáo precision/recall/F1 kèm khoảng tin cậy Wilson 95%, sai lệch thời gian trung bình và FP theo giờ.
"""

from __future__ import annotations

import math


def wilson_interval(successes: int, total: int, z: float = 1.96) -> tuple[float, float] | None:
    if total <= 0:
        return None
    p = successes / total
    denom = 1 + z * z / total
    centre = (p + z * z / (2 * total)) / denom
    margin = z * math.sqrt(p * (1 - p) / total + z * z / (4 * total * total)) / denom
    return (round(max(0.0, centre - margin), 4), round(min(1.0, centre + margin), 4))


def match_events(pred: list[dict], truth: list[dict], tol_s: float = 1.0, duration_s: float | None = None) -> dict:
    """Khớp tham lam theo thời gian gần nhất (cùng approach nếu có). Mỗi sự kiện chỉ khớp một lần.

    pred/truth: danh sách dict có khoá `t` (giây) và tuỳ chọn `approach_id`.
    duration_s: tổng thời lượng video để tính FP/giờ.
    """
    unmatched_truth = list(range(len(truth)))
    tp, fp_items, pairs = 0, [], []
    for p in sorted(pred, key=lambda e: e["t"]):
        best, best_dt = None, tol_s + 1e-9
        for idx in unmatched_truth:
            g = truth[idx]
            if "approach_id" in g and "approach_id" in p and g["approach_id"] != p["approach_id"]:
                continue
            dt = abs(g["t"] - p["t"])
            if dt <= tol_s and dt < best_dt:
                best, best_dt = idx, dt
        if best is None:
            fp_items.append(p)
        else:
            unmatched_truth.remove(best)
            tp += 1
            pairs.append({"pred_t": p["t"], "truth_t": truth[best]["t"], "dt": round(best_dt, 3)})
    fp, fn = len(fp_items), len(unmatched_truth)
    precision = tp / (tp + fp) if tp + fp else None
    recall = tp / (tp + fn) if tp + fn else None
    f1 = 2 * precision * recall / (precision + recall) if precision and recall else (0.0 if tp + fp + fn else None)
    return {
        "tp": tp,
        "fp": fp,
        "fn": fn,
        "precision": precision,
        "recall": recall,
        "f1": f1,
        "precision_ci95": wilson_interval(tp, tp + fp),
        "recall_ci95": wilson_interval(tp, tp + fn),
        "mean_abs_dt_s": round(sum(m["dt"] for m in pairs) / len(pairs), 3) if pairs else None,
        "fp_per_hour": round(fp / (duration_s / 3600.0), 2) if duration_s else None,
        "tolerance_s": tol_s,
        "matched": pairs,
        "false_positives": [e["t"] for e in fp_items],
        "missed": [truth[i]["t"] for i in unmatched_truth],
    }
