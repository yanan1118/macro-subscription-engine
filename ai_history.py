"""
ai_history.py
AI Capital Cycle 历史回填与阈值回测（2019 年至今，季度）。

做什么：
1. 从 SEC EDGAR companyfacts 回填五家买方（MSFT、AMZN、GOOGL、META、ORCL）的季度
   经营现金流、现金资本开支、融资租赁新增、债务发行/偿还、股票发行与回购。
2. 计算每家公司的季度 T2b、TTM T2b 和简化 T2a（净债务融资 ÷ 资本开支）。
3. 按日历季度对齐（Oracle 等非日历财年取最近的日历季度末），算五家聚合指标。
4. 用暂定的预警规则逐季回测，输出每季触发了哪些条件，以及历史上的个体压力区间。

原则：
- 只读，不改 ai-capital-data.json，不写 "verified"；结果全部是 Derived。
- 主口径为「现金资本开支」：五家都有统一的 XBRL 标签，口径一致，适合回测。
  含融资租赁的口径只在有 XBRL 标签时提供，作为参考。
- 信用传导和需求恶化两条证据链无法从财报 XBRL 得到，回测里标为 not_evaluable。

用法：
    set SEC_USER_AGENT=Minerva Invest you@example.com
    python ai_history.py --out ai-capital-history.json

Railway 接口：GET /api/ai-capital/history?token=...（需要 DRAFT_TOKEN，缓存 24 小时）
"""
import argparse
import hmac
import json
import os
import sys
import threading
import time
from datetime import date, datetime, timezone

from ai_capital import (
    COMPANIES as _BASE_COMPANIES,
    Q_MAX,
    _d,
    _dedupe,
    _facts,
    discover_quarter_ends,
    fetch_companyfacts,
    instant_value,
    quarter_value,
)

COMPANIES = dict(_BASE_COMPANIES)
COMPANIES["ORCL"] = {"cik": 1341439, "name_hint": "ORACLE", "fye_month": 5}

START = date(2019, 1, 1)      # 回测起点（TTM 需要再往前 3 个季度的数据）

TAGS = {
    "ocf": ["NetCashProvidedByUsedInOperatingActivities"],
    "capex_cash": ["PaymentsToAcquirePropertyPlantAndEquipment", "PaymentsToAcquireProductiveAssets"],
    "fl_additions": ["RightOfUseAssetObtainedInExchangeForFinanceLeaseLiability"],
    "debt_issued": ["ProceedsFromIssuanceOfLongTermDebt", "ProceedsFromIssuanceOfSeniorLongTermDebt",
                    "ProceedsFromIssuanceOfDebt", "ProceedsFromDebtNetOfIssuanceCosts",
                    "ProceedsFromDebtMaturingInMoreThanThreeMonths",          # MSFT
                    "ProceedsFromIssuanceOfUnsecuredDebt"],
    "debt_repaid": ["RepaymentsOfLongTermDebt", "RepaymentsOfSeniorDebt", "RepaymentsOfDebt",
                    "RepaymentsOfDebtMaturingInMoreThanThreeMonths",          # MSFT
                    "RepaymentsOfDebtAndCapitalLeaseObligations",             # GOOGL（含融资租赁本金）
                    "RepaymentsOfUnsecuredDebt"],
    "equity_issued": ["ProceedsFromIssuanceOfCommonStock"],
    "dividends": ["PaymentsOfDividendsCommonStock", "PaymentsOfDividends"],
    "preferred_issued": ["ProceedsFromIssuanceOfConvertiblePreferredStock"],   # GOOGL 2026
    "buybacks": ["PaymentsForRepurchaseOfCommonStock"],
    # ---- 资金去向拆分（PR #8）：只用于解释「其他流量」，不进入任何定级规则
    "inv_total": ["NetCashProvidedByUsedInInvestingActivities"],
    "fin_total": ["NetCashProvidedByUsedInFinancingActivities"],
    "fx": ["EffectOfExchangeRateOnCashCashEquivalentsRestrictedCashAndRestrictedCashEquivalents",
           "EffectOfExchangeRateOnCashAndCashEquivalents"],
    "acquisitions": ["PaymentsToAcquireBusinessesNetOfCashAcquired",
                     "PaymentsToAcquireBusinessesAndInterestInAffiliates"],
    "strategic_investments": ["PaymentsToAcquireEquityMethodInvestments",
                              "PaymentsToAcquireOtherInvestments"],
    "lease_principal": ["FinanceLeasePrincipalPayments", "RepaymentsOfLongTermCapitalLeaseObligations"],
    "st_debt_net": ["ProceedsFromRepaymentsOfCommercialPaper", "ProceedsFromRepaymentsOfShortTermDebt"],
    # ---- 投资活动细项（PR #9，2026-12-15 诊断后补充）。companyfacts 不含公司自定义标签，
    # 例如 MSFT 的「并购及购买无形资产」与「出售投资」，这些会落在 untagged_investing
    "sec_purchases": ["PaymentsToAcquireMarketableSecurities", "PaymentsToAcquireAvailableForSaleSecuritiesDebt",
                      "PaymentsToAcquireInvestments"],
    "sec_sales": ["ProceedsFromSaleAndMaturityOfMarketableSecurities",
                  "ProceedsFromSaleAndMaturityOfAvailableForSaleSecurities",
                  "ProceedsFromSaleMaturityAndCollectionsOfInvestments",
                  "ProceedsFromMaturitiesPrepaymentsAndCallsOfAvailableForSaleSecurities"],
    "other_inv_sales": ["ProceedsFromSaleAndMaturityOfOtherInvestments"],
    "other_investing": ["PaymentsForProceedsFromOtherInvestingActivities"],   # 正数＝净流出
    "share_tax_withholding": ["PaymentsRelatedToTaxWithholdingForShareBasedCompensation"],
}

# 规则参数 v2（2026-12-15 回测后修订，与 ai-capital-data.json 的 alert_framework 一致）
# - Level 2 核心门槛：聚合 TTM T2b 严格低于 1.000（等于 1.000 不触发）
# - 「TTM 连续两季下降」只作趋势说明，不单独触发任何级别
# - 同比下降条件只在季度 T2b 低于 1.2 时计入
# - T2a 观察线 40% 与回归线 25%：按 TTM、含股权口径（t2a_ext_ttm）计算；季度 T2a 只作参考
# - 40% 观察线需连续两季达到或超过才算越过（排除 2020Q3 单季的机会性融资）
# v2.3（2026-12-15）：只补充定义，阈值不变。核心 CapEx＝现金流量表购建固定资产支出（本文件的 capex_cash）；
# 尚未交付的资本项目预付款（如 MSFT 服务器部件应收款）单独记录，不计入核心 CapEx；
# 融资租赁新增单独记录（capex_incl_fl）；供应链投入不计入 hyperscaler CapEx。
# 命名：核心 T2a＝t2a_ext_ttm（承载 40%/25%）；T2a-Net＝consumed_financing.absorbed_clamped_to_capex（辅助，不触发）。
RULES_VERSION = "v2.3-2026-12-15"
RULES = {
    "coverage_line": 1.00,
    "stress_line": 0.90,
    "yoy_drop_pp": 10.0,
    "yoy_precondition_q_below": 1.20,
    "min_firms_below": 2,
    "stress_persistence_q": 2,
    "t2a_observation": 0.40,
    "t2a_release": 0.25,
    "t2a_basis": "ttm_ext",
    "t2a_observation_persistence_q": 2,
}


# ---------------------------------------------------------------- 单家公司
# 融资类现金流：某季在 10-Q 里没有这一行时（当季为 0），XBRL 不会有对应的 YTD 事实，
# 下一季就无法做 YTD 相减。对这些项目允许回退：上一期 YTD 缺失时，用同一财年里更早的
# 最长 YTD，没有则按 0 处理。结果标记 ytd_fallback，以免把补算当成直接披露。
FLOW_FALLBACK_KEYS = {"debt_issued", "debt_repaid", "equity_issued", "preferred_issued", "buybacks", "dividends",
                      "acquisitions", "strategic_investments", "lease_principal", "st_debt_net",
                      "sec_purchases", "sec_sales", "other_inv_sales", "other_investing", "share_tax_withholding"}
# 拆分用的可选行项目：缺失按 0 计入 TTM，但记录缺失季度数（*_missing_q）
DETAIL_KEYS = ("acquisitions", "strategic_investments", "lease_principal", "st_debt_net", "fx",
               "sec_purchases", "sec_sales", "other_inv_sales", "other_investing", "share_tax_withholding")

# 季末余额（instant）：现金及等价物 + 短期投资。不含长期投资。
CASH_TAGS = ["CashAndCashEquivalentsAtCarryingValue"]
STI_TAGS = ["MarketableSecuritiesCurrent", "ShortTermInvestments", "AvailableForSaleSecuritiesDebtSecuritiesCurrent"]


def _inst(cf, tags, end_s):
    for tag in tags:
        r = instant_value(_dedupe(_facts(cf, tag), instant=True), end_s)
        if r:
            return round(r[0] / 1e9, 3), tag
    return None, None


def _ytd_fallback(facts, end_s):
    e = _d(end_s)
    ytds = [f for f in facts if abs((_d(f["end"]) - e).days) <= 3 and _dur(f) > Q_MAX]
    if not ytds:
        return None
    ytd = min(ytds, key=_dur)
    s0 = _d(ytd["start"])
    earlier = [f for f in facts if abs((_d(f["start"]) - s0).days) <= 3
               and (e - _d(f["end"])).days >= 75 and _d(f["end"]) > s0]
    prev = max(earlier, key=lambda f: f["end"])["val"] if earlier else 0.0
    return ytd["val"] - prev


def _dur(f):
    return (_d(f["end"]) - _d(f["start"])).days


def _q(cf, key, end_s, flags=None):
    """按标签优先级取单季度数值（美元十亿），返回 (value, tag) 或 (None, None)"""
    for tag in TAGS[key]:
        facts = _dedupe(_facts(cf, tag), instant=False)
        r = quarter_value(facts, end_s)
        if r:
            return round(r[0] / 1e9, 3), tag
    if key in FLOW_FALLBACK_KEYS:
        for tag in TAGS[key]:
            v = _ytd_fallback(_dedupe(_facts(cf, tag), instant=False), end_s)
            if v is not None:
                if flags is not None:
                    flags.append(key)
                return round(v / 1e9, 3), tag
    return None, None


def nearest_calendar_quarter(e):
    best = None
    for y in (e.year - 1, e.year, e.year + 1):
        for q, (m, d) in enumerate(((3, 31), (6, 30), (9, 30), (12, 31)), start=1):
            c = date(y, m, d)
            if best is None or abs((e - c).days) < abs((e - best[0]).days):
                best = (c, f"{y}Q{q}")
    return best[1]


def _ratio(a, b):
    if a is None or b is None or b <= 0:
        return None
    return round(a / b, 4)


def firm_series(cf, cfg):
    ends = [e for e in discover_quarter_ends(cf, cfg["fye_month"], 48)
            if e >= date(START.year - 1, 1, 1)]
    rows = []
    for e in ends:
        end_s = e.isoformat()
        row = {"period_end": end_s, "cal_q": nearest_calendar_quarter(e), "tags": {}, "ytd_fallback": []}
        for key in TAGS:
            v, tag = _q(cf, key, end_s, row["ytd_fallback"])
            row[key] = v
            if tag:
                row["tags"][key] = tag
        cash, ctag = _inst(cf, CASH_TAGS, end_s)
        sti, stag = _inst(cf, STI_TAGS, end_s)
        row["cash_sec"] = round(cash + (sti or 0.0), 3) if cash is not None else None
        row["cash"] = cash
        row["sti"] = round(sti or 0.0, 3) if cash is not None else None
        if ctag:
            row["tags"]["cash"] = ctag
        if stag:
            row["tags"]["short_term_investments"] = stag
        cap = row["capex_cash"]
        row["capex_incl_fl"] = (round(cap + row["fl_additions"], 3)
                                if cap is not None and row["fl_additions"] is not None else None)
        row["t2b_q"] = _ratio(row["ocf"], cap)
        if row["debt_issued"] is not None or row["debt_repaid"] is not None:
            net = (row["debt_issued"] or 0.0) - (row["debt_repaid"] or 0.0)
            row["net_debt"] = round(net, 3)
            row["t2a_debt_q"] = _ratio(net, cap) if cap else None
        else:
            row["net_debt"] = None
            row["t2a_debt_q"] = None
        # 扩展 T2a：净债务 + 普通股 + 优先股发行。股票发行缺标签视为 0（公司没有该行）；
        # 注意 MSFT/ORCL 的普通股发行包含员工持股计划收入，金额小但并非融资
        if row["net_debt"] is not None and cap:
            ext = row["net_debt"] + (row["equity_issued"] or 0.0) + (row["preferred_issued"] or 0.0)
            row["t2a_ext_q"] = _ratio(ext, cap)
        else:
            row["t2a_ext_q"] = None
        rows.append(row)

    # 公司历史上报告过债务标签、但某季缺失：视为当季没有发行/偿还（记 0），并标记 assumed_zero
    has_debt_tags = any(r["net_debt"] is not None for r in rows)
    for row in rows:
        row["net_debt_assumed_zero"] = False
        if row["net_debt"] is None and has_debt_tags and row["capex_cash"]:
            row["net_debt"] = 0.0
            row["net_debt_assumed_zero"] = True
            row["t2a_debt_q"] = 0.0
            ext = (row["equity_issued"] or 0.0) + (row["preferred_issued"] or 0.0)
            row["t2a_ext_q"] = _ratio(ext, row["capex_cash"])

    # TTM：要求连续 4 个季度都有数，且时间跨度约一年
    for i, row in enumerate(rows):
        row["t2b_ttm"] = None
        row["ocf_ttm"] = row["capex_ttm"] = None
        row["net_debt_ttm"] = row["equity_ttm"] = row["t2a_debt_ttm"] = row["t2a_ext_ttm"] = None
        if i < 3:
            continue
        win = rows[i - 3:i + 1]
        span = (_d(win[-1]["period_end"]) - _d(win[0]["period_end"])).days
        if not 250 <= span <= 300:
            continue
        if any(w["ocf"] is None or w["capex_cash"] is None for w in win):
            continue
        row["ocf_ttm"] = round(sum(w["ocf"] for w in win), 3)
        row["capex_ttm"] = round(sum(w["capex_cash"] for w in win), 3)
        row["t2b_ttm"] = _ratio(row["ocf_ttm"], row["capex_ttm"])
        if all(w["net_debt"] is not None for w in win):
            nd = sum(w["net_debt"] for w in win)
            eq = sum((w["equity_issued"] or 0.0) + (w["preferred_issued"] or 0.0) for w in win)
            row["net_debt_ttm"] = round(nd, 3)
            row["equity_ttm"] = round(eq, 3)
            row["t2a_debt_ttm"] = _ratio(nd, row["capex_ttm"])
            row["t2a_ext_ttm"] = _ratio(nd + eq, row["capex_ttm"])
        row["returns_ttm"] = round(sum((w["buybacks"] or 0.0) + (w.get("dividends") or 0.0) for w in win), 3)

    # 现金对账：现金余额同比变化 vs 外部融资
    for i, row in enumerate(rows):
        row["cash_change_ttm"] = row["ext_ttm"] = row["retained_share"] = row["other_flows_ttm"] = None
        if i < 4 or row.get("t2a_ext_ttm") is None:
            continue
        prev = rows[i - 4]
        if not 330 <= (_d(row["period_end"]) - _d(prev["period_end"])).days <= 400:
            continue
        if row["cash_sec"] is None or prev["cash_sec"] is None:
            continue
        chg = row["cash_sec"] - prev["cash_sec"]
        ext = row["net_debt_ttm"] + row["equity_ttm"]
        row["cash_change_ttm"] = round(chg, 3)
        row["ext_ttm"] = round(ext, 3)
        row["retained_share"] = _ratio(chg, ext) if ext > 0 else None
        # 其他流量 = 现金变化 − (OCF − capex + 外部融资 − 股东回报)；负值为对外投资、并购、租赁本金等
        row["other_flows_ttm"] = round(chg - (row["ocf_ttm"] - row["capex_ttm"] + ext - row["returns_ttm"]), 3)
        _uses_of_funds(row, rows[i - 3:i + 1], prev)
    return rows


def _uses_of_funds(row, win, prev):
    """资金来源与去向（TTM）。恒等式：
    Δ(现金+短期投资) = OCF + 投资活动合计 + 融资活动合计 + 汇率 + Δ短期投资（+ 受限现金等口径差）
    因此 其他流量 = (投资活动合计 + capex) + Δ短期投资 + (融资活动合计 − 外部融资 + 股东回报) + 汇率 + 残差。
    - long_term_investing = 投资活动合计 + capex + Δ短期投资：并购、长期证券、战略投资等（不含 capex）
    - financing_other = 融资活动合计 − 外部融资 + 股东回报：租赁本金、商业票据净额、员工股票代扣税等
    外部融资（T2a 分子）不含商业票据/短期借款，这里单独列出 st_debt_net，便于判断是否漏计。"""
    ext, chg, cap, ocf = row["ext_ttm"], row["cash_change_ttm"], row["capex_ttm"], row["ocf_ttm"]
    u = {}
    for k in DETAIL_KEYS:
        vals = [w.get(k) for w in win]
        u[k] = round(sum(v or 0.0 for v in vals), 3)
        u[k + "_missing_q"] = sum(v is None for v in vals)
    inv = [w.get("inv_total") for w in win]
    fin = [w.get("fin_total") for w in win]
    sti_chg = (row["sti"] - prev["sti"]) if row.get("sti") is not None and prev.get("sti") is not None else None
    if None not in inv and sti_chg is not None:
        u["investing_ex_capex"] = round(sum(inv) + cap, 3)
        u["sti_change"] = round(sti_chg, 3)
        u["long_term_investing"] = round(sum(inv) + cap + sti_chg, 3)
    else:
        u["investing_ex_capex"] = u["sti_change"] = u["long_term_investing"] = None
    # 投资活动拆分（流出为负）：证券净买卖、战略投资净额、并购、其他投资项、未打标签的剩余
    if u["investing_ex_capex"] is not None:
        u["securities_net"] = round(u["sec_sales"] - u["sec_purchases"], 3)
        u["strategic_net"] = round(u["other_inv_sales"] - u["strategic_investments"], 3)
        u["untagged_investing"] = round(u["investing_ex_capex"] - u["securities_net"] - u["strategic_net"]
                                        + u["acquisitions"] + u["other_investing"], 3)
        # 短期投资余额变化中，无法用证券买卖解释的部分（估值变化、重分类、长短期划分）。
        # 只有当公司的有价证券基本都列为流动资产时才有解释力
        u["sti_change_non_trade"] = round(u["sti_change"] + u["securities_net"], 3)
    else:
        u["securities_net"] = u["strategic_net"] = u["untagged_investing"] = u["sti_change_non_trade"] = None
    if None not in fin:
        u["financing_other"] = round(sum(fin) - ext + row["returns_ttm"], 3)
    else:
        u["financing_other"] = None
    if u["long_term_investing"] is not None and u["financing_other"] is not None:
        # 汇率、受限现金、标签口径差都落在这里；绝对值大说明拆分不可靠
        u["residual"] = round(row["other_flows_ttm"] - u["long_term_investing"] - u["financing_other"] - u["fx"], 3)
    else:
        u["residual"] = None
    # 已消耗的外部融资：融来但没有留在现金余额里的部分
    u["financing_absorbed"] = round(ext - chg, 3)
    ext_pos = max(ext, 0.0)
    u["financing_absorbed_clamped"] = round(min(max(ext - chg, 0.0), ext_pos), 3)
    # capex 缺口（OCF 不够付 capex 的部分）；钱可互换，外部资金实际支付 capex 只能给区间：
    # 下限＝OCF 先付 capex（外部资金只填缺口），上限＝外部资金先付 capex
    gap = max(cap - ocf, 0.0)
    u["capex_gap"] = round(gap, 3)
    u["capex_ext_funded_min"] = round(min(u["financing_absorbed_clamped"], gap), 3)
    u["capex_ext_funded_max"] = round(min(u["financing_absorbed_clamped"], cap), 3)
    row["uses_of_funds_ttm"] = u


# ---------------------------------------------------------------- 聚合与回测
def aggregate(firms):
    by_q = {}
    for tk, rows in firms.items():
        for r in rows:
            by_q.setdefault(r["cal_q"], {})[tk] = r
    out = []
    for cq in sorted(by_q):
        members = by_q[cq]
        if set(members) != set(firms):
            continue
        rs = list(members.values())
        if any(r["ocf"] is None or r["capex_cash"] is None for r in rs):
            continue
        ocf = sum(r["ocf"] for r in rs)
        cap = sum(r["capex_cash"] for r in rs)
        row = {
            "cal_q": cq,
            "ocf": round(ocf, 3),
            "capex_cash": round(cap, 3),
            "t2b_q": _ratio(ocf, cap),
            "below_q": sorted(tk for tk, r in members.items() if r["t2b_q"] is not None and r["t2b_q"] < RULES["coverage_line"]),
        }
        row["below_q_capex_share"] = _ratio(sum(members[t]["capex_cash"] for t in row["below_q"]), cap) or 0.0
        if all(r.get("t2a_debt_ttm") is not None for r in rs):
            cap_ttm = sum(r["capex_ttm"] for r in rs)
            row["t2a_debt_ttm"] = _ratio(sum(r["net_debt_ttm"] for r in rs), cap_ttm)
            row["t2a_ext_ttm"] = _ratio(sum(r["net_debt_ttm"] + r["equity_ttm"] for r in rs), cap_ttm)
        else:
            row["t2a_debt_ttm"] = row["t2a_ext_ttm"] = None
        row["ytd_fallback"] = sorted(f"{tk}:{k}" for tk, r in members.items() for k in r.get("ytd_fallback", []))
        if all(r.get("cash_change_ttm") is not None for r in rs):
            chg = sum(r["cash_change_ttm"] for r in rs)
            ext = sum(r["ext_ttm"] for r in rs)
            row["cash_check"] = {
                "cash_sec": round(sum(r["cash_sec"] for r in rs), 3),
                "cash_change_ttm": round(chg, 3),
                "ext_ttm": round(ext, 3),
                "ocf_minus_capex_ttm": round(sum(r["ocf_ttm"] - r["capex_ttm"] for r in rs), 3),
                "returns_ttm": round(sum(r["returns_ttm"] for r in rs), 3),
                "other_flows_ttm": round(sum(r["other_flows_ttm"] for r in rs), 3),
                "retained_share": _ratio(chg, ext) if ext > 0 else None,
                "per_firm": {tk: {"cash_sec": r["cash_sec"], "cash_change_ttm": r["cash_change_ttm"],
                                  "ext_ttm": r["ext_ttm"], "returns_ttm": r["returns_ttm"],
                                  "other_flows_ttm": r["other_flows_ttm"], "retained_share": r["retained_share"]}
                             for tk, r in members.items()},
            }
        else:
            row["cash_check"] = None
        row["consumed_financing"] = _consumed(members) if row["cash_check"] else None
        if all(r["t2b_ttm"] is not None for r in rs):
            row["t2b_ttm"] = _ratio(sum(r["ocf_ttm"] for r in rs), sum(r["capex_ttm"] for r in rs))
            row["below_ttm"] = sorted(tk for tk, r in members.items() if r["t2b_ttm"] < RULES["coverage_line"])
        else:
            row["t2b_ttm"] = None
            row["below_ttm"] = None
        nets = [r["net_debt"] for r in rs]
        row["t2a_debt_q"] = _ratio(sum(nets), cap) if all(n is not None for n in nets) else None
        row["missing_debt"] = sorted(tk for tk, r in members.items() if r["net_debt"] is None)
        row["debt_assumed_zero"] = sorted(tk for tk, r in members.items() if r.get("net_debt_assumed_zero"))
        if all(n is not None for n in nets):
            ext = sum(r["net_debt"] + (r["equity_issued"] or 0.0) + (r["preferred_issued"] or 0.0) for r in rs)
            row["t2a_ext_q"] = _ratio(ext, cap)
        else:
            row["t2a_ext_q"] = None
        out.append(row)

    for i, row in enumerate(out):
        prev = out[i - 4] if i >= 4 and _yoy_ok(out[i - 4]["cal_q"], row["cal_q"]) else None
        row["t2b_q_yoy_pp"] = (round((row["t2b_q"] - prev["t2b_q"]) * 100, 1)
                               if prev and row["t2b_q"] is not None and prev["t2b_q"] is not None else None)
    return [r for r in out if r["cal_q"] >= f"{START.year}Q1"]


def _consumed(members):
    """辅助指标（不触发任何级别）：已消耗外部融资 ÷ capex，以及外部资金实际支付 capex 的区间"""
    rs = [r for r in members.values() if r.get("uses_of_funds_ttm")]
    if len(rs) != len(members):
        return None
    cap = sum(r["capex_ttm"] for r in rs)
    s = lambda k: round(sum(r["uses_of_funds_ttm"][k] for r in rs), 3)
    def opt(k):
        v = [r["uses_of_funds_ttm"][k] for r in rs]
        return round(sum(v), 3) if None not in v else None
    out = {
        "capex_ttm": round(cap, 3),
        "ext_ttm": round(sum(r["ext_ttm"] for r in rs), 3),
        "cash_change_ttm": round(sum(r["cash_change_ttm"] for r in rs), 3),
        "financing_absorbed": s("financing_absorbed"),
        "financing_absorbed_clamped": s("financing_absorbed_clamped"),
        "capex_gap": s("capex_gap"),
        "capex_ext_funded_min": s("capex_ext_funded_min"),
        "capex_ext_funded_max": s("capex_ext_funded_max"),
        "long_term_investing": opt("long_term_investing"),
        "financing_other": opt("financing_other"),
        "acquisitions": s("acquisitions"),
        "strategic_investments": s("strategic_investments"),
        "lease_principal": s("lease_principal"),
        "st_debt_net": s("st_debt_net"),
        "securities_net": opt("securities_net"),
        "strategic_net": opt("strategic_net"),
        "other_investing": s("other_investing"),
        "untagged_investing": opt("untagged_investing"),
        "sti_change_non_trade": opt("sti_change_non_trade"),
        "share_tax_withholding": s("share_tax_withholding"),
        "fx": s("fx"),
        "residual": opt("residual"),
        "role": "auxiliary; no level trigger",
    }
    out["absorbed_to_capex"] = _ratio(out["financing_absorbed"], cap)
    out["absorbed_clamped_to_capex"] = _ratio(out["financing_absorbed_clamped"], cap)
    out["capex_ext_funded_share_min"] = _ratio(out["capex_ext_funded_min"], cap)
    out["capex_ext_funded_share_max"] = _ratio(out["capex_ext_funded_max"], cap)
    out["per_firm"] = {tk: r["uses_of_funds_ttm"] for tk, r in members.items()}
    return out


def _yoy_ok(a, b):
    return int(b[:4]) - int(a[:4]) == 1 and a[4:] == b[4:]


def evaluate(agg):
    """逐季应用暂定规则。只能评估现金链；信用链、需求链标为 not_evaluable。"""
    for i, row in enumerate(agg):
        q = row["t2b_q"]
        c1 = {
            "q_below_coverage": q is not None and q < RULES["coverage_line"],
            "yoy_drop": (q is not None and q < RULES["yoy_precondition_q_below"]
                         and row["t2b_q_yoy_pp"] is not None
                         and row["t2b_q_yoy_pp"] <= -RULES["yoy_drop_pp"]),
            "breadth": len(row["below_q"]) >= RULES["min_firms_below"],
        }
        ttm = row["t2b_ttm"]
        prev_ttm = agg[i - 1]["t2b_ttm"] if i >= 1 else None
        prev2_ttm = agg[i - 2]["t2b_ttm"] if i >= 2 else None
        c2 = {
            "ttm_below_coverage": ttm is not None and ttm < RULES["coverage_line"],   # 严格小于
        }
        trend = {"ttm_declining_2q": None not in (ttm, prev_ttm, prev2_ttm) and ttm < prev_ttm < prev2_ttm}
        n = RULES["stress_persistence_q"]
        window = [r["t2b_ttm"] for r in agg[max(0, i - n + 1):i + 1]]
        cash_chain = len(window) == n and all(v is not None and v < RULES["stress_line"] for v in window)
        level = 0
        if c1["q_below_coverage"] and (c1["yoy_drop"] or c1["breadth"]):
            level = 1
        if c2["ttm_below_coverage"]:
            level = 2
        row["conditions"] = {**c1, **c2, "cash_chain_stress": cash_chain,
                             "credit_chain": "not_evaluable", "demand_chain": "not_evaluable"}
        row["trend"] = trend    # 趋势说明，不参与定级
        t2a = row.get("t2a_ext_ttm")
        prev_t2a = agg[i - 1].get("t2a_ext_ttm") if i >= 1 else None
        row["t2a_signals"] = {
            "basis": RULES["t2a_basis"],
            "value": t2a,
            "at_or_above_observation": t2a is not None and t2a >= RULES["t2a_observation"],
            "observation_crossed_2q": None not in (t2a, prev_t2a) and t2a >= RULES["t2a_observation"]
                                      and prev_t2a >= RULES["t2a_observation"],
            "below_release_2q": None not in (t2a, prev_t2a) and t2a < RULES["t2a_release"] and prev_t2a < RULES["t2a_release"],
        }
        row["level_cash_only"] = level
        row["level_note"] = ("Level 3 needs 2 of 3 chains; only the cash chain is evaluable from filings"
                             if cash_chain else None)
    return agg


def firm_episodes(firms):
    """个体压力区间：TTM T2b 连续 >= 2 季低于 stress_line"""
    eps = []
    n = RULES["stress_persistence_q"]
    for tk, rows in firms.items():
        run = []
        for r in rows + [{"t2b_ttm": None, "period_end": None}]:
            v = r["t2b_ttm"]
            if v is not None and v < RULES["stress_line"]:
                run.append(r)
                continue
            if len(run) >= n:
                eps.append({"ticker": tk, "start": run[0]["period_end"], "end": run[-1]["period_end"],
                            "quarters": len(run), "min_t2b_ttm": min(x["t2b_ttm"] for x in run)})
            run = []
    return sorted(eps, key=lambda e: e["start"])


def build_history(fetcher=None, now=None):
    fetcher = fetcher or fetch_companyfacts
    now = now or datetime.now(timezone.utc)
    firms, errors = {}, {}
    for tk, cfg in COMPANIES.items():
        try:
            firms[tk] = firm_series(fetcher(cfg["cik"], cfg["name_hint"]), cfg)
        except Exception as e:
            errors[tk] = f"{type(e).__name__}: {e}"
    agg = evaluate(aggregate(firms)) if firms and not errors else []
    return {
        "generated_at": now.strftime("%Y-%m-%dT%H:%M:%SZ"),
        "source": "SEC EDGAR XBRL companyfacts (10-Q/10-K, first-filed values)",
        "status": "Derived",
        "basis": "cash capex (PaymentsToAcquirePropertyPlantAndEquipment or ProductiveAssets); "
                 "capex_incl_fl only where finance lease additions are tagged",
        "rules": RULES,
        "rules_version": RULES_VERSION,
        "rules_status": "v2 after 2019-2026 backtest; v2.3 adds the Core CapEx Definition (no threshold change); Level 2 may also be raised by independent credit/demand evidence assessed manually",
        "aggregate": agg,
        "firm_episodes": firm_episodes(firms),
        "firms": {tk: [r for r in rows if r["period_end"] >= START.isoformat()] for tk, rows in firms.items()},
        "errors": errors,
    }


# ---------------------------------------------------------------- Railway 接口
try:
    from fastapi import APIRouter, HTTPException

    router = APIRouter()
    _CACHE = {"ts": 0.0, "payload": None}
    _LOCK = threading.Lock()
    CACHE_TTL = 24 * 3600

    @router.get("/api/ai-capital/history")
    def ai_capital_history(token: str = "", refresh: int = 0, view: str = "full"):
        required = os.environ.get("DRAFT_TOKEN", "")
        if not required or not hmac.compare_digest(token or "", required):
            raise HTTPException(status_code=403, detail="forbidden")
        with _LOCK:
            fresh = _CACHE["payload"] and time.time() - _CACHE["ts"] < CACHE_TTL
            if fresh and not refresh:
                return summarize(_CACHE["payload"], view)
            payload = build_history()
            if payload["errors"] and _CACHE["payload"]:
                return summarize({**_CACHE["payload"], "last_refresh_errors": payload["errors"]}, view)
            _CACHE.update(ts=time.time(), payload=payload)
            return summarize(payload, view)
    @router.get("/api/ai-capital/history/tags")
    def ai_capital_history_tags(ticker: str, token: str = "", kind: str = "financing"):
        """诊断：列出某家公司 XBRL 里与债务/融资有关的标签，用来补齐 TAGS"""
        required = os.environ.get("DRAFT_TOKEN", "")
        if not required or not hmac.compare_digest(token or "", required):
            raise HTTPException(status_code=403, detail="forbidden")
        cfg = COMPANIES.get(ticker.upper())
        if not cfg:
            raise HTTPException(status_code=404, detail="unknown ticker")
        return {"ticker": ticker.upper(), "kind": kind,
                "tags": financing_tags(fetch_companyfacts(cfg["cik"], cfg["name_hint"]), kind=kind)}
except ImportError:
    router = None


TAG_KEYWORDS = {
    "financing": ("Debt", "Borrow", "Notes", "CommercialPaper", "Repayment", "Proceeds"),
    "investing": ("PaymentsToAcquire", "PaymentsForProceedsFrom", "ProceedsFromSale", "ProceedsFromMaturit",
                  "Investments", "MarketableSecurities", "Lease", "InvestingActivities"),
}


def summarize(payload, view="full"):
    """view=latest：只返回最近 8 个季度的聚合摘要和最新一季的分公司资金去向，方便复制"""
    if view != "latest":
        return payload
    agg = payload.get("aggregate") or []
    keep = ("cal_q", "t2b_q", "t2b_ttm", "t2a_ext_ttm", "level_cash_only")
    rows = []
    for r in agg[-8:]:
        x = {k: r.get(k) for k in keep}
        cc = r.get("cash_check") or {}
        x["cash_check"] = {k: v for k, v in cc.items() if k != "per_firm"} or None
        cf = r.get("consumed_financing") or {}
        x["consumed_financing"] = {k: v for k, v in cf.items() if k != "per_firm"} or None
        rows.append(x)
    last = agg[-1] if agg else {}
    return {
        "generated_at": payload.get("generated_at"),
        "rules_version": payload.get("rules_version"),
        "view": "latest",
        "aggregate_recent": rows,
        "latest_per_firm": (last.get("consumed_financing") or {}).get("per_firm"),
        "errors": payload.get("errors"),
        **({"last_refresh_errors": payload["last_refresh_errors"]} if "last_refresh_errors" in payload else {}),
    }


def financing_tags(cf, since="2019-01-01", kind="financing"):
    keys = TAG_KEYWORDS.get(kind, TAG_KEYWORDS["financing"])
    out = []
    for tag, node in cf.get("facts", {}).get("us-gaap", {}).items():
        if not any(k in tag for k in keys):
            continue
        facts = [f for f in node.get("units", {}).get("USD", [])
                 if f.get("form") in ("10-Q", "10-K") and f.get("end", "") >= since and "start" in f]
        if facts:
            last = max(facts, key=lambda f: f["end"])
            out.append({"tag": tag, "n": len(facts), "last_end": last["end"], "last_val_bn": round(last["val"] / 1e9, 3)})
    return sorted(out, key=lambda x: (-x["n"], x["tag"]))


def _main():
    ap = argparse.ArgumentParser(description="Backfill AI capital cycle history from SEC EDGAR")
    ap.add_argument("--out", required=True)
    args = ap.parse_args()
    h = build_history()
    with open(args.out, "w", encoding="utf-8") as f:
        json.dump(h, f, ensure_ascii=False, indent=2)
    for row in h["aggregate"]:
        print(row["cal_q"], row["t2b_q"], row["t2b_ttm"], "L", row["level_cash_only"], ",".join(row["below_q"]))
    for e in h["firm_episodes"]:
        print("EPISODE", e)
    for tk, err in h["errors"].items():
        print("ERROR:", tk, err)
    return 1 if h["errors"] else 0


if __name__ == "__main__":
    sys.exit(_main())
