import { queryParams, type RouteQueryOptions, type RouteDefinition, type RouteFormDefinition } from './../../wayfinder'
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



const api = {
    plan: Object.assign(plan, plan),
}

export default api