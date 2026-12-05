import { ref } from 'vue'
import axios from 'axios'

export function useGameScores() {
    const loading = ref(false)
    const summary = ref(null)
    const leaderboard = ref([])
    const personalHistory = ref([])
    const personalBest = ref(null)

    async function loadSummary() {
        loading.value = true
        try {
            const { data } = await axios.get('/api/v2/game-scores')
            summary.value = data
        } catch (e) {
            console.error('Error loading game scores:', e)
        } finally {
            loading.value = false
        }
    }

    async function loadGameScores(game) {
        loading.value = true
        try {
            const { data } = await axios.get('/api/v2/game-scores', { params: { game } })
            leaderboard.value = data.leaderboard || []
            personalHistory.value = data.personal_history || []
            personalBest.value = data.personal_best
        } catch (e) {
            console.error('Error loading game scores:', e)
        } finally {
            loading.value = false
        }
    }

    async function saveScore(game, score, extra = {}) {
        try {
            const { data } = await axios.post('/api/v2/game-scores', {
                game,
                score,
                ...extra,
            })
            return data
        } catch (e) {
            console.error('Error saving score:', e)
            return null
        }
    }

    return {
        loading,
        summary,
        leaderboard,
        personalHistory,
        personalBest,
        loadSummary,
        loadGameScores,
        saveScore,
    }
}
