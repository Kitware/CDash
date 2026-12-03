import { primarySortField } from '../sorting/sortFields';

/**
 * The results of a project or SubProject as the legacy APIs report them: the number of builds whose
 * configure and build steps had errors, warnings or neither, and the number of tests which weren't
 * run, failed or passed.
 */

const SECTIONS = {
  configure: ['nconfigureerror', 'nconfigurewarning', 'nconfigurepass'],
  build: ['nbuilderror', 'nbuildwarning', 'nbuildpass'],
  test: ['ntestfail', 'ntestnotrun', 'ntestpass'],
};

/**
 * The columns of the results tables.  Columns with a problem are highlighted with that CSS class when
 * their value is above zero.
 */
export const RESULT_COLUMNS = [
  { name: 'configure-errors', field: 'nconfigureerror', section: 'configure', title: 'Error', problem: 'error' },
  { name: 'configure-warnings', field: 'nconfigurewarning', section: 'configure', title: 'Warning', problem: 'warning' },
  { name: 'configure-passed', field: 'nconfigurepass', section: 'configure', title: 'Pass', problem: null },
  { name: 'build-errors', field: 'nbuilderror', section: 'build', title: 'Error', problem: 'error' },
  { name: 'build-warnings', field: 'nbuildwarning', section: 'build', title: 'Warning', problem: 'warning' },
  { name: 'build-passed', field: 'nbuildpass', section: 'build', title: 'Pass', problem: null },
  { name: 'tests-not-run', field: 'ntestnotrun', section: 'test', title: 'Not Run', problem: 'warning' },
  { name: 'tests-failed', field: 'ntestfail', section: 'test', title: 'Fail', problem: 'error' },
  { name: 'tests-passed', field: 'ntestpass', section: 'test', title: 'Pass', problem: null },
];

function hasResults(results, fields) {
  return fields.some((field) => results[field] !== 0);
}

/**
 * @param {Object} results A project or SubProject.
 * @param {'configure'|'build'|'test'} section
 * @returns {boolean} Whether there are any results for a section.
 */
export function sectionHasResults(results, section) {
  return hasResults(results, SECTIONS[section]);
}

/**
 * The CSS class of a result: problems are highlighted, and sections without results aren't colored.
 *
 * @param {Object} results A project or SubProject.
 * @param {Object} column One of RESULT_COLUMNS.
 * @returns {string}
 */
export function resultClass(results, column) {
  if (column.problem !== null && results[column.field] > 0) {
    return column.problem;
  }
  return sectionHasResults(results, column.section) ? 'normal' : '';
}

/**
 * Move SubProjects without any results to the bottom, and above them those without results for the
 * section being sorted by.  Sorting by start time moves the SubProjects which have never submitted, and
 * so have no start time, to the bottom.  Sorting by name doesn't move any SubProjects.
 *
 * @param {Object[]} subprojects SubProjects sorted by sortFields.
 * @param {string[]} sortFields
 * @returns {Object[]}
 */
export function showEmptySubProjectsLast(subprojects, sortFields) {
  const field = primarySortField(sortFields);
  if (field === 'starttime') {
    return [
      ...subprojects.filter((subproject) => subproject.starttime !== 'NA'),
      ...subprojects.filter((subproject) => subproject.starttime === 'NA'),
    ];
  }

  const section = Object.values(SECTIONS).find((fields) => fields.includes(field));
  if (section === undefined) {
    return subprojects;
  }

  const allFields = Object.values(SECTIONS).flat();
  const empty = subprojects.filter((subproject) => !hasResults(subproject, allFields));
  const nonempty = subprojects.filter((subproject) => hasResults(subproject, allFields));
  return [
    ...nonempty.filter((subproject) => hasResults(subproject, section)),
    ...nonempty.filter((subproject) => !hasResults(subproject, section)),
    ...empty,
  ];
}
