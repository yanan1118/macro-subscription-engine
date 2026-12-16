"""每周快照：从 SEC EDGAR 重算 AI Capital Cycle 历史，写入 data/ai-history/。

- full-latest.json：完整输出（覆盖写入，旧版本保存在 git 历史里）
- latest.json：与接口 ?view=latest 相同的精简摘要
- summary/YYYY-MM-DD.json：当天的精简摘要存档
有任何公司报错时不写文件、返回非零，避免用不完整的数据覆盖上一版。
"""
import json
import os
import sys
from datetime import datetime, timezone

sys.path.insert(0, os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
from ai_history import build_history, summarize  # noqa: E402


def write(path, obj):
    os.makedirs(os.path.dirname(path), exist_ok=True)
    with open(path, "w", encoding="utf-8") as f:
        json.dump(obj, f, ensure_ascii=False, indent=2)
        f.write("\n")


def main(out_dir="data/ai-history", build=build_history):
    h = build()
    if h.get("errors"):
        print("ERRORS, snapshot not written:", json.dumps(h["errors"], ensure_ascii=False))
        return 1
    s = summarize(h, "latest")
    day = datetime.now(timezone.utc).strftime("%Y-%m-%d")
    write(os.path.join(out_dir, "full-latest.json"), h)
    write(os.path.join(out_dir, "latest.json"), s)
    write(os.path.join(out_dir, "summary", day + ".json"), s)
    last = s["aggregate_recent"][-1] if s.get("aggregate_recent") else {}
    print("snapshot", day, last.get("cal_q"), "T2b TTM", last.get("t2b_ttm"), "level", last.get("level_cash_only"))
    return 0


if __name__ == "__main__":
    sys.exit(main())
