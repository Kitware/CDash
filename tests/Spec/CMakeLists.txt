function(add_js_unit_test TestName)
  add_test(
    NAME "Spec/${TestName}"
    COMMAND "node_modules/.bin/vitest" "run" "tests/Spec/${TestName}.spec.js"
    WORKING_DIRECTORY "${CDash_SOURCE_DIR}"
  )
  set_property(GLOBAL APPEND PROPERTY CDASH_REGISTERED_TEST_FILES "tests/Spec/${TestName}.spec.js")
endfunction()

add_js_unit_test(build-histogram)
add_js_unit_test(csrf-fetch)
add_js_unit_test(flame-chart-layout)
add_js_unit_test(legacy-cookies)
add_js_unit_test(legacy-filter-urls)
add_js_unit_test(legacy-pagination)
add_js_unit_test(legacy-sorting)
add_js_unit_test(legacy-subprojects)
add_js_unit_test(legacy-timeline)
add_js_unit_test(project-builds)
add_js_unit_test(repository-integrations)
add_js_unit_test(testing-day)
add_js_unit_test(trend-filters)
add_js_unit_test(utils)
