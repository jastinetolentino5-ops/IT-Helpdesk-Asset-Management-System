import { useEffect, useState } from 'react'
import { Clock, Play, Save, CheckCircle2 } from 'lucide-react'
import api from '../api/axios'

export default function SlaSettingsPage() {
  const [policies, setPolicies] = useState([])
  const [loading, setLoading] = useState(true)
  const [message, setMessage] = useState('')
  const [evalResult, setEvalResult] = useState(null)
  const [evaluating, setEvaluating] = useState(false)

  useEffect(() => {
    api
      .get('/sla-policies')
      .then((res) => setPolicies(res.data.data))
      .finally(() => setLoading(false))
  }, [])

  const updateLocal = (id, field, value) => {
    setPolicies((prev) =>
      prev.map((p) => (p.id === id ? { ...p, [field]: Number(value) } : p))
    )
  }

  const handleSave = async (policy) => {
    setMessage('')
    await api.put(`/sla-policies/${policy.id}`, {
      response_time_minutes: policy.response_time_minutes,
      resolution_time_minutes: policy.resolution_time_minutes,
      warning_threshold_percent: policy.warning_threshold_percent,
    })
    setMessage(`Saved SLA policy for "${policy.priority.toUpperCase()}" priority!`)
  }

  const handleEvaluate = async () => {
    setEvaluating(true)
    setMessage('')
    try {
      const res = await api.post('/sla-policies/evaluate')
      setEvalResult(res.data.data)
    } finally {
      setEvaluating(false)
    }
  }

  const formatDuration = (mins) => {
    if (mins < 60) return `${mins} min`
    const hrs = Math.round((mins / 60) * 10) / 10
    return `${hrs} hr${hrs === 1 ? '' : 's'}`
  }

  if (loading) return <p className="text-slate-400">Loading SLA policies...</p>

  return (
    <div className="space-y-6 max-w-5xl">
      <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
          <h2 className="text-2xl font-bold text-white flex items-center gap-2">
            <Clock className="w-6 h-6 text-amber-400" />
            SLA Management
          </h2>
          <p className="text-sm text-slate-400">
            Configure response & resolution targets per priority level and monitor SLA compliance
          </p>
        </div>

        <button
          onClick={handleEvaluate}
          disabled={evaluating}
          className="inline-flex items-center gap-2 px-4 py-2.5 rounded-lg bg-amber-500 hover:bg-amber-400 disabled:opacity-50 text-slate-950 font-semibold text-sm cursor-pointer"
        >
          <Play className="w-4 h-4" />
          {evaluating ? 'Scanning...' : 'Run SLA Breach Check'}
        </button>
      </div>

      {message && (
        <div className="p-3 rounded-lg bg-emerald-500/10 border border-emerald-500/30 text-emerald-400 text-sm flex items-center gap-2">
          <CheckCircle2 className="w-4 h-4" />
          {message}
        </div>
      )}

      {evalResult && (
        <div className="grid grid-cols-2 sm:grid-cols-4 gap-4">
          <div className="bg-slate-900 border border-slate-800 rounded-xl p-4">
            <p className="text-xs text-slate-400">Active Tickets Checked</p>
            <p className="text-2xl font-bold text-white mt-1">{evalResult.checked}</p>
          </div>
          <div className="bg-slate-900 border border-slate-800 rounded-xl p-4">
            <p className="text-xs text-slate-400">Warnings Sent</p>
            <p className="text-2xl font-bold text-amber-400 mt-1">{evalResult.warnings_sent}</p>
          </div>
          <div className="bg-slate-900 border border-slate-800 rounded-xl p-4">
            <p className="text-xs text-slate-400">New Breaches Found</p>
            <p className="text-2xl font-bold text-red-400 mt-1">{evalResult.breaches_detected}</p>
          </div>
          <div className="bg-slate-900 border border-slate-800 rounded-xl p-4">
            <p className="text-xs text-slate-400">SLA Compliance Rate</p>
            <p className="text-2xl font-bold text-emerald-400 mt-1">{evalResult.compliance_rate}%</p>
          </div>
        </div>
      )}

      <div className="bg-slate-900 border border-slate-800 rounded-xl overflow-hidden">
        <div className="overflow-x-auto">
          <table className="w-full text-left text-sm">
            <thead>
              <tr className="border-b border-slate-800 text-slate-400">
                <th className="px-4 py-3">Priority</th>
                <th className="px-4 py-3">Response Target (minutes)</th>
                <th className="px-4 py-3">Resolution Target (minutes)</th>
                <th className="px-4 py-3">Warning Alert (%)</th>
                <th className="px-4 py-3 text-right">Action</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-800/70">
              {policies.map((p) => (
                <tr key={p.id}>
                  <td className="px-4 py-3.5">
                    <span className="uppercase font-bold text-white">{p.priority}</span>
                    <p className="text-xs text-slate-500">
                      {formatDuration(p.response_time_minutes)} resp · {formatDuration(p.resolution_time_minutes)} resolve
                    </p>
                  </td>
                  <td className="px-4 py-3.5">
                    <input
                      type="number"
                      min={5}
                      value={p.response_time_minutes}
                      onChange={(e) => updateLocal(p.id, 'response_time_minutes', e.target.value)}
                      className="w-28 px-3 py-1.5 rounded-lg bg-slate-800 border border-slate-700 text-white"
                    />
                  </td>
                  <td className="px-4 py-3.5">
                    <input
                      type="number"
                      min={15}
                      value={p.resolution_time_minutes}
                      onChange={(e) => updateLocal(p.id, 'resolution_time_minutes', e.target.value)}
                      className="w-28 px-3 py-1.5 rounded-lg bg-slate-800 border border-slate-700 text-white"
                    />
                  </td>
                  <td className="px-4 py-3.5">
                    <input
                      type="number"
                      min={50}
                      max={95}
                      value={p.warning_threshold_percent}
                      onChange={(e) => updateLocal(p.id, 'warning_threshold_percent', e.target.value)}
                      className="w-24 px-3 py-1.5 rounded-lg bg-slate-800 border border-slate-700 text-white"
                    />
                  </td>
                  <td className="px-4 py-3.5 text-right">
                    <button
                      onClick={() => handleSave(p)}
                      className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-sky-500 hover:bg-sky-400 text-slate-950 font-semibold text-xs cursor-pointer"
                    >
                      <Save className="w-3.5 h-3.5" />
                      Save
                    </button>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </div>
    </div>
  )
}