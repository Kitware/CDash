import { primarySortField } from '../../shared/legacy/sorting/sortFields';

/**
 * angularOrderBy.js puts missing values first when sorting in descending order.  This keeps builds
 * without results at the bottom of the project builds page's build group tables regardless of the
 * sort order.
 */

/**
 * Move expected builds which haven't submitted to the bottom, and above them the builds without
 * results for the section ("update", "configure", "compilation" or "test") being sorted by.
 *
 * @param {Object[]} builds Builds sorted by sortFields.
 * @param {string[]} sortFields
 * @returns {Object[]}
 */
export function showEmptyBuildsLast(builds, sortFields) {
  const expected = builds.filter((build) => 'expectedandmissing' in build);
  const submitted = builds.filter((build) => !('expectedandmissing' in build));

  const field = primarySortField(sortFields);
  // Only the sections' fields, e.g. "compilation.error", can be missing.
  if (field === null || !field.includes('.')) {
    return [...submitted, ...expected];
  }

  const section = field.substring(0, field.indexOf('.'));
  return [
    ...submitted.filter((build) => section in build),
    ...submitted.filter((build) => !(section in build)),
    ...expected,
  ];
}
