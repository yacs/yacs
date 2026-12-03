<?php

/** 
 * Client class for matomo server.
 * For server side tracking features.
 * 
 * 
 * @see https://developer.matomo.org/api-reference/PHP-Matomo-Tracker
 * 
 * @author devalxr
 * @reference
 * @license http://www.gnu.org/copyleft/lesser.txt GNU Lesser General Public License
 */


Class tracker {

    /**
     * Matomo is called while the page is being rendered: never wait for it long
     * @see _init()
     */
    const CONNECT_TIMEOUT = 1;
    const REQUEST_TIMEOUT = 2;

    /**
     * after a failure, Matomo is left alone for this number of seconds
     * @see _send()
     */
    const PAUSE_DELAY = 60;
    const PAUSE_FILE = 'temporary/matomo.pause';

    private $tracker;
    private $active = 'N';
    private $idsite = 1;
    private $url = '';
    private $token = '';
    private $trackAll = 'N';
    private $dimension = 0;
    
    /**
     * load parameters for tracking
     * reply false if parameters aren't valid
     * 
     * @global type $context
     * @return bool
     */
    private function _checkContext() : bool {
        global $context;
        
        Safe::load('parameters/matomo.include.php');
        
        // not configured yet, same as not active -- do not log it, this is called on every page
        if(!isset($context['matomo_active']))
            return false;
        
        $this->active           = $context['matomo_active'];
        if($this->active !== 'Y') return false;
        
        $this->url              = $context['matomo_url'];
        $this->idsite           = (int) $context['matomo_idsite'];
        $this->token            = $context['matomo_token'];
        $this->trackAll         = $context['matomo_trackAll'];
        $this->dimension        = isset($context['matomo_dimension_status']) ? (int) $context['matomo_dimension_status'] : 0;
        
        
        return true;
    }
    
    /**
     * initialize matomo php client tracker
     * to be called prior to any recording
     * 
     * @global type $context
     */
    private function _init() {
        global $context;
        
        // -- Matomo Tracking API init -- 
        require_once 'MatomoTracker.php';
        
        MatomoTracker::$URL = $this->url;
        
        $matomoTracker = new MatomoTracker( $this->idsite );
        // Specify an API token with at least Write permission, so the Visitor IP address can be recorded 
        // Learn more about token_auth: https://matomo.org/faq/general/faq_114/
        $matomoTracker->setTokenAuth($this->token);

        // the default timeouts are 300 and 600 seconds, which freeze the page, and the
        // whole hosting account if the Matomo server shares it -- see trackHook()
        // older versions of the library have no connect timeout, the request timeout covers it
        if(method_exists($matomoTracker, 'setRequestConnectTimeout'))
            $matomoTracker->setRequestConnectTimeout(self::CONNECT_TIMEOUT);
        $matomoTracker->setRequestTimeout(self::REQUEST_TIMEOUT);

        // status of the surfer, in a custom dimension declared in Matomo, if any -- never the identity,
        // so that statistics stay anonymous
        if($this->dimension > 0)
            $matomoTracker->setCustomDimension($this->dimension, self::_status());

        // TODO
        // set latitude and longitude if well known (hmtl5)
        
        $this->tracker = $matomoTracker;
    }
    
    /**
     * status of the surfer, as sent to Matomo
     *
     * @return string 'associate', 'member', 'subscriber' or 'anonymous'
     */
    private static function _status() {
        if(Surfer::is_associate())
            return 'associate';
        if(Surfer::is_member())
            return 'member';
        if(Surfer::is_logged())
            return 'subscriber';
        return 'anonymous';
    }

    /**
     * send one request to Matomo, without breaking the page if it fails
     *
     * On error, a single line is logged, and Matomo is not called anymore during PAUSE_DELAY seconds,
     * so that pages are not slowed down while the Matomo server is unreachable.
     *
     * @param callable function to call on the tracker
     * @return mixed the reply of Matomo, or false on error
     */
    private function _send($call) {
        global $context;

        $pause = $context['path_to_root'].self::PAUSE_FILE;
        if(($stamp = @filemtime($pause)) && ($stamp > time() - self::PAUSE_DELAY))
            return false;

        try {
            $this->_init();
            return $call($this->tracker);

        } catch(\Throwable $e) {
            Safe::touch($pause);
            Logger::remember('included/tomato/tracker.php: Matomo is unreachable, paused for '.self::PAUSE_DELAY.' seconds', $e->getMessage());
            return false;
        }
    }

    /**
     * public function to load parameters
     * @see configure.php
     */
    public function loadConf() {
        $this->_checkContext();
    }
    
    public function ping() {
        if(!$this->_checkContext()) return false;

        // do not count robots as visitors
        if(Surfer::is_crawler()) return false;

        return $this->_send(function($tracker) { return $tracker->doPing(); });
    }
    
    /**
     * to be called by heartbeat hook
     * @see control/scan.php
     * @see users/heartbeat.php
     * 
     * @return string
     */
    public static function pingHook() {
        
        $tracker = new tracker();
        
        $job = $tracker->ping();
        
        return 'Ping triggered with Matomo : ' .(($job)?'pass':'blocked');
    }
    
    /**
     * track a page
     * use page title setted in $context
     * 
     * @global type $context
     * @return boolean
     */
    public function trackPage() {
        global $context;
        
        if(!$this->_checkContext()) return false;
        
        // by default do not track page without "index" mention
        $block = !isset($context['robots']) || $context['robots'] !== 'index,follow';
        if( $this->trackAll === 'N' && $block ) return false;

        // do not count robots as visitors -- each tracking request costs a process on the server
        if(Surfer::is_crawler()) return false;

        // Sends Tracker request via http
        $title = isset($context['page_title']) ? $context['page_title'] : '';
        return $this->_send(function($tracker) use ($title) { return $tracker->doTrackPageView($title); });
    }
    
    /**
     * to be called by finalize hook, for automatic tracking of page
     * @see shared/global.php::render_skin() and shared/global.php::finalize_page()
     * @see control/scan.php
     * 
     * @return string
     */
    public static function trackHook() {
        
        $tracker = new tracker();
        
        $job = $tracker->trackPage();
        
        return 'Page tracking triggered with Matomo : ' .(($job)?'pass':'blocked');
    }
    
    /**
     * record a event in matomo
     * 
     * @param string $category
     * @param string $action
     * @param string|bool $name
     * @param float|bool $value
     * @return boolean
     */
    public function trackEvent($category, $action, $name = false, $value = false) {
        
        if(!$this->_checkContext()) return false;

        // do not count robots as visitors
        if(Surfer::is_crawler()) return false;

        return $this->_send(function($tracker) use ($category, $action, $name, $value) {
            return $tracker->doTrackEvent($category, $action, $name, $value);
        });
    }
    
}
