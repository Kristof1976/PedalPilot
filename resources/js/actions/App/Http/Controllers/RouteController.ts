import { queryParams, type RouteQueryOptions, type RouteDefinition, type RouteFormDefinition } from './../../../../wayfinder'
/**
* @see \App\Http\Controllers\RouteController::plan
* @see app/Http/Controllers/RouteController.php:20
* @route '/api/plan'
*/
export const plan = (options?: RouteQueryOptions): RouteDefinition<'post'> => ({
    url: plan.url(options),
    method: 'post',
})

plan.definition = {
    methods: ["post"],
    url: '/api/plan',
} satisfies RouteDefinition<["post"]>

/**
* @see \App\Http\Controllers\RouteController::plan
* @see app/Http/Controllers/RouteController.php:20
* @route '/api/plan'
*/
plan.url = (options?: RouteQueryOptions) => {




    return plan.definition.url + queryParams(options)
}

/**
* @see \App\Http\Controllers\RouteController::plan
* @see app/Http/Controllers/RouteController.php:20
* @route '/api/plan'
*/
plan.post = (options?: RouteQueryOptions): RouteDefinition<'post'> => ({
    url: plan.url(options),
    method: 'post',
})

/**
* @see \App\Http\Controllers\RouteController::plan
* @see app/Http/Controllers/RouteController.php:20
* @route '/api/plan'
*/
const planForm = (options?: RouteQueryOptions): RouteFormDefinition<'post'> => ({
    action: plan.url(options),
    method: 'post',
})

/**
* @see \App\Http\Controllers\RouteController::plan
* @see app/Http/Controllers/RouteController.php:20
* @route '/api/plan'
*/
planForm.post = (options?: RouteQueryOptions): RouteFormDefinition<'post'> => ({
    action: plan.url(options),
    method: 'post',
})

plan.form = planForm

/**
* @see \App\Http\Controllers\RouteController::reverseGeocode
* @see app/Http/Controllers/RouteController.php:257
* @route '/api/geocode/reverse'
*/
export const reverseGeocode = (options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: reverseGeocode.url(options),
    method: 'get',
})

reverseGeocode.definition = {
    methods: ["get","head"],
    url: '/api/geocode/reverse',
} satisfies RouteDefinition<["get","head"]>

/**
* @see \App\Http\Controllers\RouteController::reverseGeocode
* @see app/Http/Controllers/RouteController.php:257
* @route '/api/geocode/reverse'
*/
reverseGeocode.url = (options?: RouteQueryOptions) => {




    return reverseGeocode.definition.url + queryParams(options)
}

/**
* @see \App\Http\Controllers\RouteController::reverseGeocode
* @see app/Http/Controllers/RouteController.php:257
* @route '/api/geocode/reverse'
*/
reverseGeocode.get = (options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: reverseGeocode.url(options),
    method: 'get',
})

/**
* @see \App\Http\Controllers\RouteController::reverseGeocode
* @see app/Http/Controllers/RouteController.php:257
* @route '/api/geocode/reverse'
*/
reverseGeocode.head = (options?: RouteQueryOptions): RouteDefinition<'head'> => ({
    url: reverseGeocode.url(options),
    method: 'head',
})

/**
* @see \App\Http\Controllers\RouteController::reverseGeocode
* @see app/Http/Controllers/RouteController.php:257
* @route '/api/geocode/reverse'
*/
const reverseGeocodeForm = (options?: RouteQueryOptions): RouteFormDefinition<'get'> => ({
    action: reverseGeocode.url(options),
    method: 'get',
})

/**
* @see \App\Http\Controllers\RouteController::reverseGeocode
* @see app/Http/Controllers/RouteController.php:257
* @route '/api/geocode/reverse'
*/
reverseGeocodeForm.get = (options?: RouteQueryOptions): RouteFormDefinition<'get'> => ({
    action: reverseGeocode.url(options),
    method: 'get',
})

/**
* @see \App\Http\Controllers\RouteController::reverseGeocode
* @see app/Http/Controllers/RouteController.php:257
* @route '/api/geocode/reverse'
*/
reverseGeocodeForm.head = (options?: RouteQueryOptions): RouteFormDefinition<'get'> => ({
    action: reverseGeocode.url({
        [options?.mergeQuery ? 'mergeQuery' : 'query']: {
            _method: 'HEAD',
            ...(options?.query ?? options?.mergeQuery ?? {}),
        }
    }),
    method: 'get',
})

reverseGeocode.form = reverseGeocodeForm

/**
* @see \App\Http\Controllers\RouteController::exportGpx
* @see app/Http/Controllers/RouteController.php:316
* @route '/api/export/gpx'
*/
export const exportGpx = (options?: RouteQueryOptions): RouteDefinition<'post'> => ({
    url: exportGpx.url(options),
    method: 'post',
})

exportGpx.definition = {
    methods: ["post"],
    url: '/api/export/gpx',
} satisfies RouteDefinition<["post"]>

/**
* @see \App\Http\Controllers\RouteController::exportGpx
* @see app/Http/Controllers/RouteController.php:316
* @route '/api/export/gpx'
*/
exportGpx.url = (options?: RouteQueryOptions) => {




    return exportGpx.definition.url + queryParams(options)
}

/**
* @see \App\Http\Controllers\RouteController::exportGpx
* @see app/Http/Controllers/RouteController.php:316
* @route '/api/export/gpx'
*/
exportGpx.post = (options?: RouteQueryOptions): RouteDefinition<'post'> => ({
    url: exportGpx.url(options),
    method: 'post',
})

/**
* @see \App\Http\Controllers\RouteController::exportGpx
* @see app/Http/Controllers/RouteController.php:316
* @route '/api/export/gpx'
*/
const exportGpxForm = (options?: RouteQueryOptions): RouteFormDefinition<'post'> => ({
    action: exportGpx.url(options),
    method: 'post',
})

/**
* @see \App\Http\Controllers\RouteController::exportGpx
* @see app/Http/Controllers/RouteController.php:316
* @route '/api/export/gpx'
*/
exportGpxForm.post = (options?: RouteQueryOptions): RouteFormDefinition<'post'> => ({
    action: exportGpx.url(options),
    method: 'post',
})

exportGpx.form = exportGpxForm

const RouteController = { plan, reverseGeocode, exportGpx }

export default RouteController