<template>
  <div>
    <template v-if="!loading">
      <div
        v-if="cdash.error"
        data-test="error-message"
      >
        {{ cdash.error }}
      </div>
      <template v-else>
        <div
          v-for="(banner, index) in cdash.banners ?? []"
          :key="index"
          name="banner"
          class="h3 text-center bg-info"
          data-test="banner"
        >
          {{ banner }}
        </div>

        <br>

        <table
          border="0"
          cellpadding="4"
          cellspacing="0"
          width="100%"
          class="tabb"
        >
          <tbody>
            <tr class="table-heading1">
              <td
                colspan="11"
                align="left"
                class="nob"
              >
                <h3>Project</h3>
              </td>
            </tr>

            <tr class="table-heading">
              <td
                align="center"
                rowspan="2"
                width="20%"
              >
                <b>Project</b>
              </td>
              <td
                align="center"
                colspan="3"
                width="20%"
              >
                <b>Configure</b>
              </td>
              <td
                align="center"
                colspan="3"
                width="20%"
              >
                <b>Build</b>
              </td>
              <td
                align="center"
                colspan="3"
                width="20%"
              >
                <b>Test</b>
              </td>
              <td
                v-if="showLastSubmission"
                align="center"
                rowspan="2"
                width="20%"
                class="nob"
              >
                <b>Start Time</b>
              </td>
            </tr>

            <tr class="table-heading">
              <td
                v-for="column in RESULT_COLUMNS"
                :key="column.field"
                align="center"
              >
                <b>{{ column.title }}</b>
              </td>
            </tr>

            <tr
              class="treven"
              data-test="project-row"
            >
              <td
                align="center"
                data-test="project"
              >
                <a
                  class="cdash-link"
                  data-test="project-link"
                  :href="`index.php?${cdash.linkparams}`"
                >
                  {{ cdash.projectname }}
                </a>
                <!-- A margin stands in for the space before the icon, which Vue's templates leave out. -->
                <a
                  class="cdash-link"
                  style="margin-left: 0.25em;"
                  data-test="project-filters-link"
                  :href="`index.php?${cdash.linkparams}&showfilters=1`"
                >
                  <img
                    border="0"
                    src="img/filter.gif"
                  >
                </a>
              </td>

              <td
                v-for="column in RESULT_COLUMNS"
                :key="column.field"
                align="center"
                :data-test="column.name"
                :class="projectResultClass(column)"
              >
                <span v-show="sectionHasResults(cdash.project, column.section)">
                  {{ cdash.project[column.field] }}
                </span>
              </td>

              <td
                v-if="showLastSubmission"
                align="center"
                class="nob"
                data-test="start-time"
              >
                {{ cdash.project.starttime }}
              </td>
            </tr>
          </tbody>
        </table>

        <SubProjectTable
          title="SubProjects"
          :subprojects="cdash.subprojects ?? []"
          :project-name-encoded="cdash.projectname_encoded"
          :date="cdash.date ?? ''"
          :show-last-submission="showLastSubmission"
          sort-cookie="cdash_subproject_sort"
        />

        <table
          width="100%"
          cellspacing="0"
          cellpadding="0"
        >
          <tbody>
            <tr>
              <td
                height="1"
                colspan="14"
                align="left"
                bgcolor="#888888"
              />
            </tr>
          </tbody>
        </table>

        <br>

        <a
          class="cdash-link"
          data-test="dependencies-link"
          :href="dependenciesUrl"
        >
          [SubProject Dependencies]
        </a>
      </template>

      <!-- The previous, latest and next days. -->
      <Teleport
        v-if="cdash.menu?.previous || cdash.menu?.current || cdash.menu?.next"
        to="#header nav.projectnav"
      >
        <HeaderNav
          :previous-url="cdash.menu.previous ?? null"
          :latest-url="cdash.menu.current ?? null"
          :next-url="cdash.menu.next ?? null"
        />
      </Teleport>
    </template>
  </div>
</template>

<script>
import ApiLoader from './shared/ApiLoader';
import HeaderNav from './page-header/HeaderNav.vue';
import { queryParams } from './shared/legacy/legacyRequest';
import SubProjectTable from './shared/legacy/subprojects/SubProjectTable.vue';
import { RESULT_COLUMNS, resultClass, sectionHasResults } from './shared/legacy/subprojects/subProjectResults';
import LegacyApi from './ViewSubProjectsPage/legacy/LegacyApi';

/**
 * The results of a project and of each of its SubProjects on a day (viewSubProjects.php).  Without a
 * date, each SubProject's results are from the last day it submitted.
 *
 * Everything is loaded from the legacy viewSubProjects API, through ViewSubProjectsPage/legacy.
 */
export default {
  name: 'ViewSubProjectsPage',

  components: {
    HeaderNav,
    SubProjectTable,
  },

  setup() {
    return { RESULT_COLUMNS, sectionHasResults };
  },

  data() {
    return {
      loading: true,
      cdash: {},
    };
  },

  computed: {
    showLastSubmission() {
      return Boolean(this.cdash.showlastsubmission);
    },

    dependenciesUrl() {
      const url = `projects/${encodeURIComponent(this.cdash.projectname)}/subprojects/dependencies`;
      return this.cdash.linkdate ? `${url}?date=${encodeURIComponent(this.cdash.linkdate)}` : url;
    },
  },

  async mounted() {
    const start = new Date().getTime();
    try {
      this.cdash = await LegacyApi.viewSubProjects(queryParams(window.location.search));
    } catch (error) {
      this.cdash = { ...error.data, error: error.message };
    }
    this.cdash.endpoint = `${this.$baseURL}/api/v1/viewSubProjects.php${window.location.search}`;
    this.loading = false;

    await this.$nextTick();
    ApiLoader.showInFooter(this.cdash, start);
  },

  methods: {
    /**
     * Unlike the SubProjects' passed builds and tests, the project's are only colored if there are any.
     */
    projectResultClass(column) {
      if (column.problem === null && column.section !== 'configure') {
        return this.cdash.project[column.field] > 0 ? 'normal' : '';
      }
      return resultClass(this.cdash.project, column);
    },
  },
};
</script>
