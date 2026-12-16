"""python -m pytest test_ai_history.py -q   （不联网，使用模拟的 companyfacts）"""
from datetime import date, timedelta

import ai_history as H


def _qends(fye_month, start=date(2017, 1, 1), stop=date(2026, 12, 1)):
    out, y = [], start.year
    while True:
        for m in range(1, 13):
            if (m - fye_month) % 3:
                continue
            nxt = date(y + (m == 12), m % 12 + 1, 1)
            e = nxt - timedelta(days=1)
            if start <= e <= stop:
                out.append(e)
        y += 1
        if date(y, 1, 1) > stop:
            return out


def _fact(start, end, val):
    return {"start": start.isoformat(), "end": end.isoformat(), "val": val,
            "form": "10-Q", "filed": (end + timedelta(days=30)).isoformat(), "accn": "0000-00-000001"}


def make_cf(fye_month, ocf_fn, capex_fn, q4_as_annual=False, debt_fn=None):
    """ocf_fn / capex_fn(end) -> 美元十亿；q4_as_annual=True 时财年第四季只给全年数，用于测试 YTD 相减"""
    ends = _qends(fye_month)
    facts = {"NetCashProvidedByUsedInOperatingActivities": [],
             "PaymentsToAcquirePropertyPlantAndEquipment": [],
             "ProceedsFromIssuanceOfLongTermDebt": [], "RepaymentsOfLongTermDebt": []}
    for i, e in enumerate(ends):
        s = (ends[i - 1] + timedelta(days=1)) if i else e - timedelta(days=90)
        fq4 = e.month == fye_month
        pairs = [("NetCashProvidedByUsedInOperatingActivities", ocf_fn),
                 ("PaymentsToAcquirePropertyPlantAndEquipment", capex_fn)]
        if debt_fn:
            pairs += [("ProceedsFromIssuanceOfLongTermDebt", lambda x: debt_fn(x)[0]),
                      ("RepaymentsOfLongTermDebt", lambda x: debt_fn(x)[1])]
        for tag, fn in pairs:
            if q4_as_annual and fq4 and i >= 3:
                # 全年 = 前三季 + 本季；9 个月 YTD 也给出
                fy_start = ends[i - 3] - timedelta(days=89)
                fy_start = (ends[i - 4] + timedelta(days=1)) if i >= 4 else fy_start
                ytd9 = sum(fn(x) for x in ends[i - 3:i]) * 1e9
                full = ytd9 + fn(e) * 1e9
                facts[tag].append({**_fact(fy_start, ends[i - 1], ytd9)})
                facts[tag].append({**_fact(fy_start, e, full), "form": "10-K"})
            else:
                facts[tag].append(_fact(s, e, fn(e) * 1e9))
    return {"facts": {"us-gaap": {t: {"units": {"USD": v}} for t, v in facts.items()}}}


def stressed_amzn(e):
    return 0.7 if date(2021, 7, 1) <= e <= date(2022, 12, 31) else 1.3


def fetcher_factory():
    cfs = {
        789019: make_cf(6, lambda e: 20.0, lambda e: 10.0),                                   # MSFT 2.0x
        1018724: make_cf(12, lambda e: 10.0 * stressed_amzn(e), lambda e: 10.0, q4_as_annual=True,
                         debt_fn=lambda e: (5.0, 1.0)),                                         # AMZN
        1652044: make_cf(12, lambda e: 15.0, lambda e: 10.0),                                   # GOOGL 1.5x
        1326801: make_cf(12, lambda e: 12.0, lambda e: 10.0),                                   # META 1.2x
        1341439: make_cf(5, lambda e: 8.0 if e < date(2025, 6, 1) else 3.0, lambda e: 10.0),    # ORCL
    }
    return lambda cik, hint: cfs[cik]


def test_calendar_alignment():
    assert H.nearest_calendar_quarter(date(2026, 8, 31)) == "2026Q3"
    assert H.nearest_calendar_quarter(date(2026, 11, 30)) == "2026Q4"
    assert H.nearest_calendar_quarter(date(2027, 2, 28)) == "2027Q1"
    assert H.nearest_calendar_quarter(date(2026, 5, 31)) == "2026Q2"


def test_firm_series_q4_from_annual_and_ttm():
    cfg = H.COMPANIES["AMZN"]
    rows = H.firm_series(fetcher_factory()(cfg["cik"], ""), cfg)
    q4_2021 = next(r for r in rows if r["period_end"] == "2021-12-31")
    assert q4_2021["ocf"] == 7.0 and q4_2021["capex_cash"] == 10.0      # Q4 = 全年 - 9M
    assert q4_2021["t2b_q"] == 0.7
    q2_2022 = next(r for r in rows if r["period_end"] == "2022-06-30")
    assert q2_2022["t2b_ttm"] == 0.7
    assert q2_2022["net_debt"] == 4.0 and q2_2022["t2a_debt_q"] == 0.4


def test_aggregate_and_levels():
    h = H.build_history(fetcher=fetcher_factory())
    assert not h["errors"]
    agg = {r["cal_q"]: r for r in h["aggregate"]}
    assert min(agg) == "2019Q1"
    # 2020：五家合计 OCF 20+13+15+12+8=68，capex 50
    assert agg["2020Q2"]["t2b_q"] == round(68 / 50, 4)
    assert agg["2020Q2"]["level_cash_only"] == 0
    # 2026Q3：ORCL 降到 3，AMZN 13 → 63/50，仍 >1
    assert agg["2026Q3"]["t2b_q"] == round(63 / 50, 4)
    assert agg["2026Q3"]["below_q"] == ["ORCL"]


def test_firm_episodes_detects_stress():
    h = H.build_history(fetcher=fetcher_factory())
    eps = [e for e in h["firm_episodes"] if e["ticker"] == "AMZN"]
    assert len(eps) == 1 and eps[0]["min_t2b_ttm"] == 0.7
    assert eps[0]["start"] <= "2022-06-30" <= eps[0]["end"]
    assert any(e["ticker"] == "ORCL" for e in h["firm_episodes"])


def test_levels_trigger_when_aggregate_falls():
    # 让所有公司在 2024 年覆盖不足，检查 Level 与现金链
    low = lambda e: 8.0 if date(2024, 1, 1) <= e <= date(2025, 6, 30) else 15.0
    cfs = {c["cik"]: make_cf(c["fye_month"], low, lambda e: 10.0) for c in H.COMPANIES.values()}
    h = H.build_history(fetcher=lambda cik, hint: cfs[cik])
    agg = {r["cal_q"]: r for r in h["aggregate"]}
    assert agg["2024Q1"]["level_cash_only"] == 1      # 季度 < 1、广度满足；TTM 1.325
    assert agg["2024Q2"]["level_cash_only"] == 1      # TTM 1.15
    assert agg["2024Q3"]["level_cash_only"] == 2      # TTM 0.975 < 1
    assert agg["2024Q4"]["level_cash_only"] == 2
    assert agg["2024Q4"]["conditions"]["cash_chain_stress"] is False   # 只有一季 TTM < 0.9
    assert agg["2025Q1"]["conditions"]["cash_chain_stress"] is True    # 连续两季
    assert agg["2025Q1"]["conditions"]["credit_chain"] == "not_evaluable"


def test_errors_are_reported_not_raised():
    def bad(cik, hint):
        raise RuntimeError("boom")
    h = H.build_history(fetcher=bad)
    assert set(h["errors"]) == set(H.COMPANIES) and h["aggregate"] == []


def _row(q, ttm, yoy=None, below=("A", "B")):
    return {"cal_q": "2026Q3", "t2b_q": q, "t2b_ttm": ttm, "t2b_q_yoy_pp": yoy, "below_q": list(below)}


def test_ttm_boundary_is_strict():
    assert H.evaluate([_row(0.9, 1.0)])[0]["level_cash_only"] == 1          # TTM = 1.000 不触发 Level 2
    assert H.evaluate([_row(0.9, 0.9999)])[0]["level_cash_only"] == 2
    assert H.evaluate([_row(1.1, 0.98, below=())])[0]["level_cash_only"] == 2   # TTM < 1 本身即 Level 2


def test_declining_trend_alone_does_not_escalate():
    rows = [_row(0.95, 1.20), _row(0.95, 1.10), _row(0.95, 1.05)]
    out = H.evaluate(rows)
    assert out[-1]["trend"]["ttm_declining_2q"] is True
    assert out[-1]["level_cash_only"] == 1
    assert "ttm_declining_2q" not in out[-1]["conditions"]


def test_yoy_drop_needs_q_below_1_2():
    assert H.evaluate([_row(2.0, 2.0, yoy=-60, below=())])[0]["conditions"]["yoy_drop"] is False
    assert H.evaluate([_row(1.15, 1.5, yoy=-15, below=())])[0]["conditions"]["yoy_drop"] is True
    assert H.evaluate([_row(1.20, 1.5, yoy=-15, below=())])[0]["conditions"]["yoy_drop"] is False


def test_financing_tags_lists_debt_tags():
    cf = {"facts": {"us-gaap": {
        "ProceedsFromDebtNetOfIssuanceCosts": {"units": {"USD": [
            {"start": "2026-01-01", "end": "2026-09-30", "val": 3e10, "form": "10-Q"}]}},
        "Revenues": {"units": {"USD": [{"start": "2026-01-01", "end": "2026-09-30", "val": 1e11, "form": "10-Q"}]}},
    }}}
    tags = H.financing_tags(cf)
    assert [t["tag"] for t in tags] == ["ProceedsFromDebtNetOfIssuanceCosts"] and tags[0]["last_val_bn"] == 30.0


def test_t2a_ext_and_aggregate_debt():
    h = H.build_history(fetcher=fetcher_factory())
    amzn = next(r for r in h["firms"]["AMZN"] if r["period_end"] == "2022-06-30")
    assert amzn["t2a_ext_q"] == 0.4                     # 无股票发行标签 → 0
    agg = {r["cal_q"]: r for r in h["aggregate"]}
    assert agg["2022Q2"]["t2a_debt_q"] is None          # 模拟数据里其他四家没有债务标签
    assert agg["2022Q2"]["missing_debt"] == ["GOOGL", "META", "MSFT", "ORCL"]


def test_missing_debt_quarter_assumed_zero_and_flagged():
    cfg = H.COMPANIES["AMZN"]
    cf = make_cf(12, lambda e: 10.0, lambda e: 10.0, debt_fn=lambda e: (5.0, 1.0))
    for tag in ("ProceedsFromIssuanceOfLongTermDebt", "RepaymentsOfLongTermDebt"):
        facts = cf["facts"]["us-gaap"][tag]["units"]["USD"]
        cf["facts"]["us-gaap"][tag]["units"]["USD"] = [f for f in facts if f["end"] != "2025-06-30"]
    rows = {r["period_end"]: r for r in H.firm_series(cf, cfg)}
    assert rows["2025-06-30"]["net_debt"] == 0.0 and rows["2025-06-30"]["net_debt_assumed_zero"] is True
    assert rows["2025-03-31"]["net_debt"] == 4.0 and rows["2025-03-31"]["net_debt_assumed_zero"] is False


def _cf_flow(facts_by_tag):
    return {"facts": {"us-gaap": {t: {"units": {"USD": v}} for t, v in facts_by_tag.items()}}}


def _f(start, end, val, form="10-Q"):
    return {"start": start, "end": end, "val": val * 1e9, "form": form, "filed": end, "accn": "x"}


def test_ytd_fallback_when_earlier_quarter_has_no_fact():
    # Q1 没有发债（10-Q 无此行），Q2 发债 8.5：只有 6M 事实，没有 3M 事实
    cf = _cf_flow({"ProceedsFromIssuanceOfLongTermDebt": [
        _f("2023-01-01", "2023-06-30", 8.5), _f("2023-01-01", "2023-09-30", 8.5)]})
    flags = []
    assert H._q(cf, "debt_issued", "2023-06-30", flags) == (8.5, "ProceedsFromIssuanceOfLongTermDebt")
    assert flags == ["debt_issued"]
    assert H._q(cf, "debt_issued", "2023-09-30")[0] == 0.0      # 9M - 6M，正常相减


def test_ytd_fallback_uses_latest_earlier_ytd():
    # 只有 3M 和 9M（缺 6M）：Q3 回退 = 9M - 3M，把 Q2+Q3 合并记在 Q3
    cf = _cf_flow({"ProceedsFromIssuanceOfCommonStock": [
        _f("2026-01-01", "2026-03-31", 10.0), _f("2026-01-01", "2026-09-30", 42.87)]})
    assert H._q(cf, "equity_issued", "2026-09-30")[0] == 32.87


def test_no_fallback_for_ocf_or_capex():
    cf = _cf_flow({"NetCashProvidedByUsedInOperatingActivities": [_f("2023-01-01", "2023-06-30", 8.5)]})
    assert H._q(cf, "ocf", "2023-06-30") == (None, None)


def test_ttm_t2a_firm_and_aggregate():
    h = H.build_history(fetcher=fetcher_factory())
    amzn = next(r for r in h["firms"]["AMZN"] if r["period_end"] == "2022-06-30")
    assert amzn["t2a_debt_ttm"] == 0.4 and amzn["t2a_ext_ttm"] == 0.4
    assert all("t2a_ext_ttm" in r for r in h["aggregate"])


def test_t2a_signals_use_ttm_ext():
    rows = [dict(_row(0.9, 1.1), t2a_ext_ttm=0.20), dict(_row(0.9, 1.1), t2a_ext_ttm=0.24),
            dict(_row(0.9, 1.1), t2a_ext_ttm=0.40)]
    out = H.evaluate(rows)
    assert out[1]["t2a_signals"]["below_release_2q"] is True
    assert out[2]["t2a_signals"]["at_or_above_observation"] is True      # 0.40 本身计入观察线
    assert out[2]["t2a_signals"]["below_release_2q"] is False
    assert out[2]["level_cash_only"] == 1                                  # T2a 不改变定级


def test_t2a_observation_needs_two_quarters():
    vals = [0.30, 0.41, 0.36, 0.41, 0.52]          # 2020 式单季触及 vs 2026 式连续
    out = H.evaluate([dict(_row(0.9, 1.1), t2a_ext_ttm=v) for v in vals])
    crossed = [r["t2a_signals"]["observation_crossed_2q"] for r in out]
    assert crossed == [False, False, False, False, True]
    assert out[1]["t2a_signals"]["at_or_above_observation"] is True


def test_cash_check_reconciles():
    """现金余额每季增加 3；外部融资每季 4（发债 5 − 还债 1）；OCF = capex：留存比例 0.75，其他流量 −4"""
    cfg = H.COMPANIES["AMZN"]
    cf = make_cf(12, lambda e: 10.0, lambda e: 10.0, debt_fn=lambda e: (5.0, 1.0))
    ends = _qends(12)
    cf["facts"]["us-gaap"]["CashAndCashEquivalentsAtCarryingValue"] = {"units": {"USD": [
        {"end": e.isoformat(), "val": (50 + 3 * i) * 1e9, "form": "10-Q", "filed": e.isoformat(), "accn": "x"}
        for i, e in enumerate(ends)]}}
    rows = {r["period_end"]: r for r in H.firm_series(cf, cfg)}
    r = rows["2025-06-30"]
    assert r["cash_change_ttm"] == 12.0 and r["ext_ttm"] == 16.0
    assert r["retained_share"] == 0.75
    assert r["other_flows_ttm"] == -4.0


def _add_flow(cf, tag, fn, ends):
    out = []
    for i, e in enumerate(ends):
        s = (ends[i - 1] + timedelta(days=1)) if i else e - timedelta(days=90)
        out.append(_fact(s, e, fn(e) * 1e9))
    cf["facts"]["us-gaap"][tag] = {"units": {"USD": out}}


def _add_inst(cf, tag, fn, ends):
    cf["facts"]["us-gaap"][tag] = {"units": {"USD": [
        {"end": e.isoformat(), "val": fn(i) * 1e9, "form": "10-Q", "filed": e.isoformat(), "accn": "x"}
        for i, e in enumerate(ends)]}}


def _uses_cf():
    """每季：OCF 10、capex 12、发债 5 还债 1、并购 2、买入短期证券 0.5、租赁本金 0.3
    投资合计 −14.5，融资合计 3.7 → 现金每季 −0.8，短期投资 +0.5"""
    ends = _qends(12)
    cf = make_cf(12, lambda e: 10.0, lambda e: 12.0, debt_fn=lambda e: (5.0, 1.0))
    _add_flow(cf, "NetCashProvidedByUsedInInvestingActivities", lambda e: -14.5, ends)
    _add_flow(cf, "NetCashProvidedByUsedInFinancingActivities", lambda e: 3.7, ends)
    _add_flow(cf, "PaymentsToAcquireBusinessesNetOfCashAcquired", lambda e: 2.0, ends)
    _add_flow(cf, "FinanceLeasePrincipalPayments", lambda e: 0.3, ends)
    _add_inst(cf, "CashAndCashEquivalentsAtCarryingValue", lambda i: 100 - 0.8 * i, ends)
    _add_inst(cf, "MarketableSecuritiesCurrent", lambda i: 20 + 0.5 * i, ends)
    return cf


def test_uses_of_funds_decomposes_other_flows():
    rows = {r["period_end"]: r for r in H.firm_series(_uses_cf(), H.COMPANIES["AMZN"])}
    r = rows["2025-06-30"]
    assert r["cash_change_ttm"] == -1.2 and r["ext_ttm"] == 16.0
    assert r["other_flows_ttm"] == -9.2
    u = r["uses_of_funds_ttm"]
    assert u["long_term_investing"] == -8.0          # −58 + 48 + 2
    assert u["sti_change"] == 2.0
    assert u["financing_other"] == -1.2              # 14.8 − 16
    assert u["residual"] == 0.0
    assert u["lease_principal"] == 1.2 and u["lease_principal_missing_q"] == 0
    assert u["st_debt_net_missing_q"] == 4


def test_consumed_financing_range():
    rows = {r["period_end"]: r for r in H.firm_series(_uses_cf(), H.COMPANIES["AMZN"])}
    u = rows["2025-06-30"]["uses_of_funds_ttm"]
    assert u["financing_absorbed"] == 17.2           # 融了 16，现金还少了 1.2
    assert u["financing_absorbed_clamped"] == 16.0   # 不超过外部融资本身
    assert u["capex_gap"] == 8.0
    assert (u["capex_ext_funded_min"], u["capex_ext_funded_max"]) == (8.0, 16.0)


def test_consumed_financing_aggregate_and_summary_view():
    cf = _uses_cf()
    firms = {"A": H.firm_series(cf, H.COMPANIES["AMZN"]), "B": H.firm_series(cf, H.COMPANIES["AMZN"])}
    agg = H.aggregate(firms)
    row = [a for a in agg if a["cal_q"] == "2025Q2"][0]
    c = row["consumed_financing"]
    assert c["capex_ttm"] == 96.0 and c["financing_absorbed"] == 34.4
    assert c["absorbed_to_capex"] == round(34.4 / 96, 4)
    assert c["capex_ext_funded_share_min"] == round(16 / 96, 4)
    assert c["role"].startswith("auxiliary")
    s = H.summarize({"generated_at": "x", "rules_version": "v", "aggregate": H.evaluate(agg), "errors": {}}, "latest")
    assert len(s["aggregate_recent"]) == 8 and "per_firm" not in s["aggregate_recent"][-1]["consumed_financing"]
    assert set(s["latest_per_firm"]) == {"A", "B"}
    assert H.summarize({"a": 1}, "full") == {"a": 1}


def test_investing_detail_split():
    """在 _uses_cf 基础上：每季买入证券 3、卖出 2.5（短期投资 +0.5 全部由交易解释）、
    其他投资项净流出 0.4、代扣税 0.2；投资合计相应改为 −14.9（capex 12 + 并购 2 + 证券 0.5 + 其他 0.4）"""
    ends = _qends(12)
    cf = _uses_cf()
    _add_flow(cf, "NetCashProvidedByUsedInInvestingActivities", lambda e: -14.9, ends)
    _add_flow(cf, "PaymentsToAcquireMarketableSecurities", lambda e: 3.0, ends)
    _add_flow(cf, "ProceedsFromSaleAndMaturityOfMarketableSecurities", lambda e: 2.5, ends)
    _add_flow(cf, "PaymentsForProceedsFromOtherInvestingActivities", lambda e: 0.4, ends)
    _add_flow(cf, "PaymentsRelatedToTaxWithholdingForShareBasedCompensation", lambda e: 0.2, ends)
    u = {r["period_end"]: r for r in H.firm_series(cf, H.COMPANIES["AMZN"])}["2025-06-30"]["uses_of_funds_ttm"]
    assert u["securities_net"] == -2.0
    assert u["strategic_net"] == 0.0
    assert u["untagged_investing"] == 0.0            # −11.6 − (−2) − 0 − 8 − 1.6
    assert u["sti_change_non_trade"] == 0.0          # +2 余额变化全部来自净买入
    assert u["share_tax_withholding"] == 0.8


def test_snapshot_writes_files_and_skips_on_error(tmp_path):
    import importlib.util, json as _j, os as _o
    spec = importlib.util.spec_from_file_location("snap", _o.path.join(_o.path.dirname(__file__), "scripts", "snapshot_ai_history.py"))
    snap = importlib.util.module_from_spec(spec); spec.loader.exec_module(snap)
    cf = _uses_cf()
    firms = {"A": H.firm_series(cf, H.COMPANIES["AMZN"])}
    ok = lambda: {"generated_at": "x", "rules_version": H.RULES_VERSION, "aggregate": H.evaluate(H.aggregate(firms)), "errors": {}}
    assert snap.main(str(tmp_path), build=ok) == 0
    latest = _j.load(open(tmp_path / "latest.json"))
    assert latest["view"] == "latest" and (tmp_path / "full-latest.json").exists()
    assert len(list((tmp_path / "summary").iterdir())) == 1
    bad = lambda: {"aggregate": [], "errors": {"MSFT": "timeout"}}
    out2 = tmp_path / "b"
    assert snap.main(str(out2), build=bad) == 1 and not out2.exists()
