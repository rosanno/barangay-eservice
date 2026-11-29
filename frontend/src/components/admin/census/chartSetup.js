import {
  Chart as ChartJS,
  ArcElement,
  BarElement,
  LineElement,
  PointElement,
  CategoryScale,
  LinearScale,
  Tooltip,
  Legend,
  Filler,
} from 'chart.js'

ChartJS.register(ArcElement, BarElement, LineElement, PointElement, CategoryScale, LinearScale, Tooltip, Legend, Filler)

ChartJS.defaults.font.family = 'inherit'
ChartJS.defaults.font.size = 12
ChartJS.defaults.color = '#5c6270'

export const PALETTE = ['#0f1e3d', '#f5a623', '#3b82f6', '#16a34a', '#e8523a', '#8b5cf6', '#14b8a6', '#94a3b8']

export const valueAxis = {
  beginAtZero: true,
  ticks: { precision: 0 },
  grid: { color: '#eef0f4' },
  border: { display: false },
}
export const categoryAxis = { grid: { display: false }, border: { display: false } }