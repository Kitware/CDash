<template>
  <table
    id="subproject"
    border="0"
    cellpadding="4"
    cellspacing="0"
    width="100%"
    class="tabb"
    data-test="subproject-table"
  >
    <thead>
      <tr class="table-heading1">
        <td
          colspan="11"
          align="left"
          class="nob"
        >
          <h3>{{ title }}</h3>
        </td>
      </tr>
      <tr class="table-heading">
        <SortableHeader
          rowspan="2"
          style="cursor: pointer; text-align: center;"
          data-test="header-subproject"
          :direction="direction('name')"
          @sort="(append) => sort('name', append)"
        >
          <b>SubProject</b>
        </SortableHeader>

        <td
          colspan="3"
          style="text-align: center;"
        >
          <b>Configure</b>
        </td>
        <td
          colspan="3"
          style="text-align: center;"
        >
          <b>Build</b>
        </td>
        <td
          colspan="3"
          style="text-align: center;"
        >
          <b>Test</b>
        </td>

        <SortableHeader
          v-if="showLastSubmission"
          rowspan="2"
          class="nob"
          style="cursor: pointer; text-align: center;"
          data-test="header-start-time"
          :direction="direction('starttime')"
          @sort="(append) => sort('starttime', append)"
        >
          <b>Start Time</b>
        </SortableHeader>
      </tr>
      <tr class="table-heading">
        <SortableHeader
          v-for="column in RESULT_COLUMNS"
          :key="column.field"
          style="cursor: pointer; text-align: center;"
          :data-test="`header-${column.name}`"
          :direction="direction(column.field)"
          @sort="(append) => sort(column.field, append)"
        >
          <b>{{ column.title }}</b>
        </SortableHeader>
      </tr>
    </thead>

    <tbody>
      <tr
        v-for="(subproject, index) in sortedSubProjects"
        :key="subproject.name"
        :class="index % 2 === 0 ? 'odd' : 'even'"
        data-test="subproject-row"
      >
        <td
          align="center"
          data-test="subproject"
        >
          <a
            class="cdash-link"
            :href="`index.php?subproject=${subproject.name_encoded}&project=${projectNameEncoded}&date=${date}`"
          >
            {{ subproject.name }}
          </a>
        </td>

        <td
          v-for="column in RESULT_COLUMNS"
          :key="column.field"
          align="center"
          :data-test="column.name"
          :class="resultClass(subproject, column)"
        >
          <span v-show="sectionHasResults(subproject, column.section)">
            {{ subproject[column.field] }}
          </span>
        </td>

        <td
          v-if="showLastSubmission"
          align="center"
          class="nob"
          data-test="start-time"
        >
          {{ subproject.starttime }}
        </td>
      </tr>
    </tbody>
  </table>
</template>

<script>
import orderBy from '../sorting/angularOrderBy';
import { useSortFields } from '../sorting/useSortFields';
import SortableHeader from '../sorting/SortableHeader.vue';
import { RESULT_COLUMNS, resultClass, sectionHasResults, showEmptySubProjectsLast } from './subProjectResults';

/**
 * The results of each of a set of SubProjects, e.g. a project's SubProjects or the dependencies of the
 * SubProject being viewed.
 */
export default {
  name: 'SubProjectTable',

  components: {
    SortableHeader,
  },

  props: {
    title: {
      type: String,
      required: true,
    },

    /** SubProjects from the legacy index or viewSubProjects API. */
    subprojects: {
      type: Array,
      required: true,
    },

    projectNameEncoded: {
      type: String,
      required: true,
    },

    date: {
      type: String,
      required: true,
    },

    /** Whether to show the SubProjects' start times, which only the viewSubProjects API returns. */
    showLastSubmission: {
      type: Boolean,
      default: false,
    },

    /** The cookie which remembers how the table is sorted. */
    sortCookie: {
      type: String,
      required: true,
    },
  },

  setup(props) {
    return { RESULT_COLUMNS, resultClass, sectionHasResults, ...useSortFields(() => props.sortCookie) };
  },

  computed: {
    sortedSubProjects() {
      return showEmptySubProjectsLast(orderBy(this.subprojects, this.sortFields), this.sortFields);
    },
  },
};
</script>
