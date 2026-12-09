import { useEffect, useState } from "react";
import { api } from "./api/client";

export default function LeaveBalance() {
  const [balances, setBalances] = useState([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState("");
  const [reloadCount, setReloadCount] = useState(0);

  useEffect(() => {
    let cancelled = false;

    async function loadBalance() {
      setLoading(true);
      setError("");

      try {
        const result = await api.getLeaveBalance();

        if (!Array.isArray(result)) {
          throw new Error("Invalid balance data.");
        }

        if (!cancelled) {
          setBalances(result);
        }
      } catch {
        if (!cancelled) {
          setBalances([]);
          setError("Could not load your leave balance. Please try again.");
        }
      } finally {
        if (!cancelled) {
          setLoading(false);
        }
      }
    }

    loadBalance();

    return () => {
      cancelled = true;
    };
  }, [reloadCount]);

  return (
    <main className="min-h-[calc(100svh-80px)] bg-[#f7f5ff] px-5 py-10">
      <div className="mx-auto max-w-5xl">
        <h1 className="text-4xl font-semibold text-[#6335d1]">
          My leave balance
        </h1>

        <p className="mt-3 text-gray-600">
          See how many leave days you have left.
        </p>

        {loading ? (
          <p role="status" className="mt-8 text-gray-600">
            Loading your balance...
          </p>
        ) : error ? (
          <div role="alert" className="mt-8 rounded-xl bg-white p-6">
            <p className="text-red-700">{error}</p>
            <button
              type="button"
              onClick={() => setReloadCount((count) => count + 1)}
              className="mt-4 cursor-pointer rounded-lg bg-[#6335d1] px-5 py-2 font-semibold text-white hover:bg-[#5330a8]"
            >
              Try again
            </button>
          </div>
        ) : balances.length === 0 ? (
          <p role="status" className="mt-8 rounded-xl bg-white p-6 text-gray-600">
            No leave balance was found for this year.
          </p>
        ) : (
          <>
            <p className="mt-8 text-sm text-gray-600">
              Year: {balances[0].year}
            </p>

            <div className="mt-4 grid gap-5 sm:grid-cols-3">
              {balances.map((balance) => (
                <div
                  key={balance.id}
                  className="rounded-xl bg-[#6335d1] p-6 text-white shadow-sm"
                >
                  <h2 className="text-sm font-semibold">
                    {balance.leave_type?.name ??
                      `Leave type ${balance.leave_type_id}`}
                  </h2>
                  <p className="mt-3 text-3xl font-bold">
                    {balance.days_per_year}
                  </p>
                  <p className="mt-1 text-sm text-white/80">
                    Days remaining
                  </p>
                </div>
              ))}
            </div>
          </>
        )}
      </div>
    </main>
  );
}