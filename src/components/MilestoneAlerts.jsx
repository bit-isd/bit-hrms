import React, { useEffect, useState } from "react";
import axios from "axios";
import RetirementNoticeModal from "./RetirementNoticeModal";
import { Pagination, QuickFilters, RecordFilters, SortHeader, useRecordPage } from "./RecordControls";
import { ClipboardList, FileText, Hourglass, RefreshCw, TriangleAlert } from "lucide-react";

export default function MilestoneAlerts({ apiBase = "/api/v1", data, loading, onRefresh, initialSubTab = "confirmation_due", onSelectStaff }) {
  const [activeSubTab, setActiveSubTab] = useState(initialSubTab);
  const [selectedNotice, setSelectedNotice] = useState(null);
  const [noticeLoading, setNoticeLoading] = useState(false);
  const [noticeError, setNoticeError] = useState("");

  useEffect(() => setActiveSubTab(initialSubTab), [initialSubTab]);

  const handleOpenNotice = async (staffId) => {
    setNoticeError("");
    setNoticeLoading(true);
    try {
      const res = await axios.get(`${apiBase}/alerts/notice-letter/${staffId}`);
      if (res.data.success) {
        setSelectedNotice({ ...res.data.data, type: activeSubTab === "confirmation_due" ? "confirmation" : "retirement" });
      } else {
        setNoticeError("Could not generate the notice. Please try again.");
      }
    } catch (err) {
      setNoticeError(err.response?.data?.message || "Could not generate the notice. Please try again.");
    } finally {
      setNoticeLoading(false);
    }
  };

  const counts = data?.counts || { confirmation_due: 0, retirements_12m: 0, retirements_6m: 0, retirements_3m: 0, overdue: 0 };
  const currentList = (data ? data[activeSubTab] || [] : []).map((staff) => ({
    ...staff,
    displayed_number: staff.ogun_employee_number || staff.staff_number,
    service_years: staff.date_of_first_appointment ? Math.floor((Date.now() - new Date(staff.date_of_first_appointment)) / (1000 * 60 * 60 * 24 * 365.25)) : null,
  }));
  const records = useRecordPage(currentList, activeSubTab);
  const departmentFilters = [...new Map(currentList.filter((staff) => staff.department?.code).map((staff) => [staff.department.code, { key: staff.department.code, label: staff.department.code }])).values()];

  return (
    <div className="space-y-6">
      {noticeError && <p role="alert" className="p-3 border border-rose-300 bg-rose-50 text-rose-800 rounded text-xs">{noticeError}</p>}
      {/* Header */}
      <div className="bg-white p-4 sm:p-5 rounded-lg border border-slate-200 shadow-xs flex flex-col sm:flex-row justify-between items-start sm:items-center gap-3">
        <div>
          <div className="flex items-center gap-2">
            <span className="text-[10px] font-bold tracking-wider px-2 py-0.5 rounded bg-amber-100 text-amber-900 uppercase">
              Statutory Governance Engine
            </span>
          </div>
          <h2 className="text-lg sm:text-xl font-bold text-slate-800 tracking-tight mt-1">
            Civil Service Milestone & Retirement Alerts
          </h2>
          <p className="text-xs text-slate-500 mt-0.5">
            Automated monitoring of mandatory 2-year confirmation and 60-year age / 35-year service statutory limits.
          </p>
        </div>
        <button
          onClick={onRefresh}
          disabled={loading}
          className="px-3 py-1.5 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded text-xs font-semibold flex items-center gap-1.5 transition-colors cursor-pointer"
        >
          <RefreshCw size={15} />
          <span>Refresh Engine</span>
        </button>
      </div>

      {/* KPI Alert Cards */}
      <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
        {/* Card 1: Confirmation Due */}
        <div
          onClick={() => setActiveSubTab("confirmation_due")}
          className={`p-4 rounded-lg border transition-all cursor-pointer ${
            activeSubTab === "confirmation_due"
              ? "bg-blue-50/80 border-blue-500 shadow-xs"
              : "bg-white border-slate-200 hover:border-blue-300"
          }`}
        >
          <div className="flex items-center justify-between">
            <span className="text-xs font-bold text-slate-600">Confirmation Due</span>
            <span className="text-[10px] px-2 py-0.5 rounded-full font-bold bg-blue-100 text-blue-800">
              Rule 020701
            </span>
          </div>
          <div className="text-2xl font-black text-blue-700 mt-1">{counts.confirmation_due}</div>
          <div className="text-[10px] text-slate-400 mt-1">Served &ge; 2 years without gazetted confirmation</div>
        </div>

        {/* Card 2: Upcoming Retirements */}
        <div
          onClick={() => setActiveSubTab("retirements_12m")}
          className={`p-4 rounded-lg border transition-all cursor-pointer ${
            activeSubTab === "retirements_12m"
              ? "bg-amber-50/80 border-amber-500 shadow-xs"
              : "bg-white border-slate-200 hover:border-amber-300"
          }`}
        >
          <div className="flex items-center justify-between">
            <span className="text-xs font-bold text-slate-600">Retirements (Next 12 Months)</span>
            <span className="text-[10px] px-2 py-0.5 rounded-full font-bold bg-amber-100 text-amber-800">
              Rule 020810
            </span>
          </div>
          <div className="text-2xl font-black text-amber-700 mt-1">{counts.retirements_12m}</div>
          <div className="text-[10px] text-slate-400 mt-1">Officers attaining age 60 or 35 years service</div>
        </div>

        {/* Card 3: Overdue Retirements */}
        <div
          onClick={() => setActiveSubTab("overdue")}
          className={`p-4 rounded-lg border transition-all cursor-pointer ${
            activeSubTab === "overdue"
              ? "bg-rose-50/80 border-rose-500 shadow-xs"
              : "bg-white border-slate-200 hover:border-rose-300"
          }`}
        >
          <div className="flex items-center justify-between">
            <span className="text-xs font-bold text-slate-600">Overdue Exits</span>
            <span className="text-[10px] px-2 py-0.5 rounded-full font-bold bg-rose-100 text-rose-800">
              Immediate Action
            </span>
          </div>
          <div className="text-2xl font-black text-rose-700 mt-1">{counts.overdue}</div>
          <div className="text-[10px] text-slate-400 mt-1">Officers past their statutory disengagement date</div>
        </div>
      </div>

      {/* Tab Table */}
      <RecordFilters search={records.search} onSearch={records.setSearch} onReset={records.reset} label="Search milestone records">
        <select aria-label="Milestone department" value={records.filter} onChange={(event) => records.setFilter(event.target.value)} className="px-3 py-2 border border-slate-300 rounded text-xs max-w-full">
          <option value="">All departments</option>
          {departmentFilters.map((department) => <option key={department.key} value={department.key}>{department.label}</option>)}
        </select>
      </RecordFilters>
      <QuickFilters options={[{ key: "confirmation_due", label: "Confirmation due" }, { key: "retirements_12m", label: "Retirements within 12 months" }, { key: "overdue", label: "Overdue exits" }]} value={activeSubTab} onChange={setActiveSubTab} label="Milestone quick filters" />
      <div className="bg-white rounded-lg border border-slate-200 shadow-xs overflow-hidden">
        <div className="p-4 border-b border-slate-100 flex items-center justify-between flex-wrap gap-2">
          <div className="font-bold text-xs text-slate-800 uppercase tracking-wider flex items-center gap-2">
            <span>
              {activeSubTab === "confirmation_due" && <><ClipboardList size={15} className="inline-block mr-1" />Officers Due for 2-Year Statutory Confirmation</>}
              {activeSubTab === "retirements_12m" && <><Hourglass size={15} className="inline-block mr-1" />Officers Due for Statutory Retirement (Next 12 Months)</>}
              {activeSubTab === "overdue" && <><TriangleAlert size={15} className="inline-block mr-1" />Officers Overdue for Statutory Retirement</>}
            </span>
            <span className="bg-slate-100 text-slate-700 text-[10px] font-bold px-2 py-0.5 rounded">
              {records.total}
            </span>
          </div>
        </div>

        <div className="overflow-x-auto">
          <table className="w-full text-left border-collapse min-w-[900px]">
            <thead>
              <tr className="bg-slate-50 text-slate-700 text-xs font-semibold uppercase border-b border-slate-200">
                <th className="py-2.5 px-3 w-10 text-center">S/N</th>
                <SortHeader label="OG No." field="displayed_number" sort={records.sort} onSort={records.onSort} className="py-2.5 px-3 min-w-[80px]" />
                <SortHeader label="Full Name" field="surname" sort={records.sort} onSort={records.onSort} className="py-2.5 px-3 min-w-[180px]" />
                <SortHeader label="Designation & Cadre" field="designation.name" sort={records.sort} onSort={records.onSort} className="py-2.5 px-3 min-w-[160px]" />
                <SortHeader label="GL" field="grade_level.level_number" sort={records.sort} onSort={records.onSort} className="py-2.5 px-3 w-16 text-center" />
                <SortHeader label="1st Appt. Date" field="date_of_first_appointment" sort={records.sort} onSort={records.onSort} className="py-2.5 px-3 min-w-[100px]" />
                {activeSubTab === "confirmation_due" ? (
                  <SortHeader label="Years in Service" field="service_years" sort={records.sort} onSort={records.onSort} className="py-2.5 px-3 min-w-[140px]" />
                ) : (
                  <SortHeader label="Retirement Date" field="expected_retirement_date" sort={records.sort} onSort={records.onSort} className="py-2.5 px-3 min-w-[140px] text-amber-800" />
                )}
                <th className="py-2.5 px-3 text-center min-w-[160px]">Actions</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100 text-xs">
              {loading ? (
                <tr>
                  <td colSpan="8" className="py-8 text-center text-slate-400">Loading statutory alerts engine...</td>
                </tr>
              ) : records.total === 0 ? (
                <tr>
                  <td colSpan="8" className="py-8 text-center text-slate-400">
                    No officers currently flagged under this statutory category.
                  </td>
                </tr>
              ) : (
                records.rows.map((staff, idx) => (
                  <tr key={staff.id} className={
                    staff.record_status === "retired" ? "staff-retired" :
                      staff.confirmation_due ? "staff-confirmation-due" :
                        staff.record_status === "suspended" ? "staff-inactive" : "hover:bg-slate-50 transition-colors"
                  }>
                    <td className="py-2.5 px-3 text-center font-mono text-slate-500 font-bold">{(records.page - 1) * records.perPage + idx + 1}</td>
                    <td className="py-2.5 px-3 font-mono font-bold text-emerald-700">
                      {staff.ogun_employee_number || staff.staff_number}
                    </td>
                    <td className="py-2.5 px-3 font-semibold text-slate-900">
                      <span className="uppercase">{staff.surname}</span>, {staff.title ? `${staff.title} ` : ""}{staff.first_name}
                      {staff.record_status === "retired"
                        ? <div className="text-xs font-bold text-rose-700">Retired — {staff.retirement_reason || "Statutory limit reached"}</div>
                        : staff.record_status === "suspended" && <div className="text-xs font-bold text-rose-700">Suspended</div>}
                    </td>
                    <td className="py-2.5 px-3">
                      <div className="font-medium text-slate-800">{staff.designation?.name}</div>
                      <div className="text-[10px] text-slate-400">{staff.department?.name}</div>
                    </td>
                    <td className="py-2.5 px-3 text-center font-bold text-slate-700 bg-slate-50/50">
                      {staff.grade_level?.name}
                    </td>
                    <td className="py-2.5 px-3 font-mono text-slate-600">
                      {staff.date_of_first_appointment}
                    </td>

                    {activeSubTab === "confirmation_due" ? (
                      <td className="py-2.5 px-3 font-bold text-blue-700">
                        {Math.floor((new Date() - new Date(staff.date_of_first_appointment)) / (1000 * 60 * 60 * 24 * 365.25))} Years (Unconfirmed)
                      </td>
                    ) : (
                      <td className="py-2.5 px-3 font-mono font-bold text-amber-800 bg-amber-50/40">
                        {staff.expected_retirement_date}
                        {staff.retirement_reason && <div className="font-sans text-[10px] text-amber-800">Trigger: {staff.retirement_reason}</div>}
                      </td>
                    )}

                    <td className="py-2.5 px-3 text-center space-x-2">
                      <button
                        onClick={() => onSelectStaff(staff)}
                        className="text-emerald-700 hover:text-emerald-900 font-bold text-xs"
                      >
                        Profile
                      </button>
                      <button
                        onClick={() => handleOpenNotice(staff.id)}
                        disabled={noticeLoading}
                        className="px-2.5 py-1 bg-amber-50 hover:bg-amber-100 text-amber-900 border border-amber-300 rounded font-semibold text-[11px] transition-colors"
                      >
                        <FileText size={14} className="inline-block mr-1" /> Generate Notice
                      </button>
                    </td>
                  </tr>
                ))
              )}
            </tbody>
          </table>
        </div>
      </div>

      {/* Notice Letter Modal */}
      <Pagination page={records.page} lastPage={records.lastPage} total={records.total} perPage={records.perPage} onPage={records.onPage} onPerPage={records.setPerPage} loading={loading} />
      <RetirementNoticeModal
        isOpen={Boolean(selectedNotice)}
        onClose={() => setSelectedNotice(null)}
        noticeData={selectedNotice}
      />
    </div>
  );
}
