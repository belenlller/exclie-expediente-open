import { ref, onBeforeUnmount } from 'vue'
import { usePage } from '@inertiajs/vue3'

let loadPromise = null

function loadGoogleMapsScript(apiKey) {
    if (loadPromise) return loadPromise
    if (window.google?.maps?.places) {
        loadPromise = Promise.resolve()
        return loadPromise
    }

    loadPromise = new Promise((resolve, reject) => {
        const script = document.createElement('script')
        script.src = `https://maps.googleapis.com/maps/api/js?key=${apiKey}&libraries=places&v=weekly&language=es-419`
        script.async = true
        script.defer = true
        script.onload = () => resolve()
        script.onerror = () => {
            loadPromise = null
            reject(new Error('Failed to load Google Maps'))
        }
        document.head.appendChild(script)
    })

    return loadPromise
}

/**
 * Composable headless para Google Places Autocomplete.
 * Usa AutocompleteSuggestions (API sin DOM) para obtener sugerencias,
 * y Place.fetchFields() para obtener componentes de dirección.
 * El UI lo controla Vuetify — sin web components ni overlays.
 * Graceful degradation: si la API no carga, no muestra sugerencias.
 */
export function useGooglePlaces() {
    const isLoaded = ref(false)
    const isLoading = ref(false)
    const suggestions = ref([])
    const showSuggestions = ref(false)

    let sessionToken = null
    let debounceTimer = null

    async function init() {
        const page = usePage()
        const apiKey = page.props.google_places_api_key

        if (!apiKey) return

        isLoading.value = true

        try {
            await loadGoogleMapsScript(apiKey)
            isLoaded.value = true
            sessionToken = new window.google.maps.places.AutocompleteSessionToken()
        } catch {
            isLoaded.value = false
        } finally {
            isLoading.value = false
        }
    }

    function fetchSuggestions(input) {
        if (!isLoaded.value || !input || input.length < 3) {
            suggestions.value = []
            showSuggestions.value = false
            return
        }

        clearTimeout(debounceTimer)
        debounceTimer = setTimeout(async () => {
            try {
                const { suggestions: results } = await window.google.maps.places.AutocompleteSuggestion.fetchAutocompleteSuggestions({
                    input,
                    sessionToken,
                    includedRegionCodes: ['mx'],
                })

                suggestions.value = results.map(s => ({
                    text: s.placePrediction.text.text,
                    placeId: s.placePrediction.placeId,
                    _raw: s,
                }))
                showSuggestions.value = suggestions.value.length > 0
            } catch {
                suggestions.value = []
                showSuggestions.value = false
            }
        }, 300)
    }

    async function selectSuggestion(suggestion) {
        showSuggestions.value = false
        suggestions.value = []

        try {
            const place = new window.google.maps.places.Place({ id: suggestion.placeId })
            await place.fetchFields({ fields: ['addressComponents'] })

            // Nuevo token para la siguiente búsqueda
            sessionToken = new window.google.maps.places.AutocompleteSessionToken()

            return parseAddressComponents(place.addressComponents || [])
        } catch {
            return null
        }
    }

    function parseAddressComponents(components) {
        const result = {
            street: '',
            streetNumber: '',
            neighborhood: '',
            postalCode: '',
            city: '',
            state: '',
        }

        for (const comp of components) {
            const types = comp.types

            if (types.includes('route')) {
                result.street = comp.longText || ''
            } else if (types.includes('street_number')) {
                result.streetNumber = comp.shortText || ''
            } else if (types.includes('sublocality_level_1') || types.includes('sublocality') || types.includes('neighborhood')) {
                result.neighborhood = comp.longText || ''
            } else if (types.includes('postal_code')) {
                result.postalCode = comp.shortText || ''
            } else if (types.includes('locality')) {
                result.city = comp.longText || ''
            } else if (types.includes('administrative_area_level_1')) {
                result.state = comp.longText || ''
            }
        }

        if (result.streetNumber && result.street) {
            result.street = `${result.street} ${result.streetNumber}`
        }

        return result
    }

    function dismiss() {
        showSuggestions.value = false
    }

    function destroy() {
        clearTimeout(debounceTimer)
        suggestions.value = []
        showSuggestions.value = false
        sessionToken = null
    }

    onBeforeUnmount(destroy)

    return {
        isLoaded,
        isLoading,
        suggestions,
        showSuggestions,
        init,
        fetchSuggestions,
        selectSuggestion,
        dismiss,
        destroy,
    }
}
