import { useEffect, useState } from "react";
import { api } from "./api/client";

function currentMonth() {
  const today = new Date();
  const year = today.getFullYear();
  const month = String(today.getMonth() + 1).padStart(2, "0");
  return `${year}-${month}`;
}

function formatDate(date) {
  return new Intl.DateTimeFormat("en-GB", {
    day: "numeric",
    month: "short",
    year: "numeric",
    timeZone: "UTC",
  }).format(new Date(`${date}T00:00:00Z`));
}

export default function DepartmentPlanning() {
  const [month, setMonth] = useState(currentMonth);
  const [planning, setPlanning] = useState(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState("");
  const [refreshCount, setRefreshCount] = useState(0);

  useEffect(() => {
    let cancelled = false;

    async function loadPlanning() {
      setLoading(true);
      setError("");

      try {
        const result = await api.getDepartmentPlanning(month);

        if (!Array.isArray(result?.absences)) {
          throw new Error("Invalid planning data");
        }

        if (!cancelled) {
          setPlanning(result);
        }
      } catch {
        if (!cancelled) {
          setPlanning(null);
          setError("Could not load the planning. Please try again.");
        }
      } finally {
        if (!cancelled) {
          setLoading(false);
        }
      }
    }

    loadPlanning();

    return () => {
      cancelled = true;
    };
  }, [month, refreshCount]);

  const [year, monthNumber] = month.split("-").map(Number);
  const firstDay = `${month}-01`;
  const lastDay = new Date(Date.UTC(year, monthNumber, 0))
    .toISOString()
    .slice(0, 10);

  const visibleAbsences = (planning?.absences ?? []).filter(
    (absence) =>
      (!absence.status ||
        absence.status === "Approved" ||
        absence.status === "Goedgekeurd") &&
      absence.start_date <= lastDay &&
      absence.end_date >= firstDay
  );

  return (
    <main className="min-h-[calc(100svh-80px)] bg-[#f7f5ff] px-5 py-10">
      <div className="mx-auto max-w-5xl">
        <h1 className="text-4xl font-semibold text-[#6335d1]">
          Department planning
        </h1>

        <p className="mt-3 text-gray-600">
          View approved absences in your department.
        </p>

        {planning?.department && (
          <p className="mt-5 font-semibold text-[#6335d1]">
            Department: {planning.department}
          </p>
        )}

        <div className="mt-8 flex flex-wrap items-end gap-4">
          <label className="block w-full max-w-xs">
            <span className="mb-2 block font-semibold text-gray-700">
              Select month
            </span>
            <input
              type="month"
              value={month}
              onChange={(event) => {
                if (event.target.value) setMonth(event.target.value);
              }}
              className="w-full rounded-lg border border-gray-300 bg-white px-4 py-3 text-gray-900 focus:outline-2 focus:outline-offset-2 focus:outline-[#6335d1]"
            />
          </label>

          <button
            type="button"
            onClick={() => setRefreshCount((count) => count + 1)}
            disabled={loading}
            className="cursor-pointer rounded-lg bg-[#6335d1] px-5 py-3 font-semibold text-white hover:bg-[#5330a8] disabled:opacity-50"
          >
            Refresh
          </button>
        </div>

        {loading ? (
          <p role="status" className="mt-8 text-gray-600">
            Loading planning...
          </p>
        ) : error ? (
          <p role="alert" className="mt-8 rounded-xl bg-white p-6 text-red-700">
            {error}
          </p>
        ) : (
          <div className="mt-8 space-y-4">
            {visibleAbsences.length === 0 ? (
              <p className="rounded-xl bg-white p-6 text-gray-600">
                No approved absences for this month.
              </p>
            ) : (
              visibleAbsences.map((absence) => (
                <article
                  key={absence.id}
                  className="rounded-xl border border-purple-100 bg-white p-5 shadow-sm sm:flex sm:items-center sm:justify-between sm:gap-6"
                >
                  <div>
                    <h2 className="text-lg font-semibold text-gray-900">
                      {absence.name}
                    </h2>
                    <p className="mt-1 text-sm text-gray-600">
                      {absence.type}
                    </p>
                  </div>

                  <p className="mt-4 font-medium text-[#6335d1] sm:mt-0">
                    {formatDate(absence.start_date)} –{" "}
                    {formatDate(absence.end_date)}
                  </p>
                </article>
              ))
            )}
          </div>
        )}
      </div>
    </main>
  );
}