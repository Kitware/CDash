import { legacyRequest } from '../../shared/legacy/legacyRequest';

/**
 * The legacy JSON API which the SubProjects page uses, so it can be replaced with its GraphQL equivalent
 * on its own.
 */

export default {
  /**
   * The results of a project and each of its SubProjects on a day.
   *
   * @param {Object<string,string>} params The page's query parameters.
   */
  viewSubProjects(params) {
    return legacyRequest('GET', 'viewSubProjects.php', { params });
  },
};
