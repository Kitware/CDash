import { describe, expect, it } from 'vitest';
import { showEmptySubProjectsLast } from '../../resources/js/vue/components/shared/legacy/subprojects/subProjectResults';

const names = (items) => items.map((item) => item.name);

describe('showEmptySubProjectsLast', () => {
  const empty = {
    name: 'empty',
    nconfigureerror: 0,
    nconfigurewarning: 0,
    nconfigurepass: 0,
    nbuilderror: 0,
    nbuildwarning: 0,
    nbuildpass: 0,
    ntestfail: 0,
    ntestnotrun: 0,
    ntestpass: 0,
  };
  const subprojects = [
    { ...empty },
    { ...empty, name: 'tested', ntestpass: 3 },
    { ...empty, name: 'built', nbuildpass: 1 },
  ];

  it('shows SubProjects without results for the sorted section last', () => {
    expect(names(showEmptySubProjectsLast(subprojects, ['-nbuildpass']))).toEqual(['built', 'tested', 'empty']);
    expect(names(showEmptySubProjectsLast(subprojects, ['ntestfail']))).toEqual(['tested', 'built', 'empty']);
  });

  it('shows SubProjects which have never submitted last when sorting by start time', () => {
    const started = [
      { name: 'never', starttime: 'NA' },
      { name: 'later', starttime: '2025-01-15 13:00:00' },
      { name: 'earlier', starttime: '2025-01-15 12:00:00' },
    ];
    expect(names(showEmptySubProjectsLast(started, ['-starttime']))).toEqual(['later', 'earlier', 'never']);
  });

  it('does not move SubProjects when sorting by name or not sorting', () => {
    expect(names(showEmptySubProjectsLast(subprojects, ['name']))).toEqual(['empty', 'tested', 'built']);
    expect(names(showEmptySubProjectsLast(subprojects, []))).toEqual(['empty', 'tested', 'built']);
  });
});
