<?php
/**
 * handle one image
 *
 * @author Bernard Paques
 * @author GnapZ
 * @tester Adivo
 * @reference
 * @license http://www.gnu.org/copyleft/lesser.txt GNU Lesser General Public License
 */

// default jpeg quality in %, the 
// lower, the more compressed the image is.
if(!defined('IMG_JPEG_QUALITY'))
    define('IMG_JPEG_QUALITY', 90);

Class Image extends Anchor {

	/**
	 * maintain image size within limits
	 *
	 * Maximum sizes for standard images and for avatars are set in the configuration panel for rendering.
	 *
	 * @see skins/configure.php
	 *
	 * @param string the full path to the original file
	 * @param boolean TRUE to set error messages, if any
	 * @param string 'standard' or 'avatar'
	 * @return TRUE on resize, FALSE otherwise
	 */
	public static function adjust($original, $verbose=TRUE, $variant='standard') {
		global $context;

                $file_name = basename($original);
                
		$open = Image::open($original);
                if($open === FALSE) return FALSE;
                
                list($image, $image_information) = $open;
                
                // actual width
		$width = $image_information[0];

		// actual height
		$height = $image_information[1];

		// limits apply to the picture as it is displayed
		$orientation = Image::get_orientation($original, $image_information);
		if($orientation >= 5)
			list($width, $height) = array($height, $width);

		// maximum width
		$maximum_width = 512;
		if(($variant == 'avatar') && isset($context['avatar_width']) && ($context['avatar_width'] > 10))
			$maximum_width = $context['avatar_width'];
		elseif(isset($context['standard_width']) && ($context['standard_width'] > 10))
			$maximum_width = $context['standard_width'];

		// maximum height
		$maximum_height = 512;
		if(($variant == 'avatar') && isset($context['avatar_height']) && ($context['avatar_height'] > 10))
			$maximum_height = $context['avatar_height'];
		elseif(isset($context['standard_height']) && ($context['standard_height'] > 10))
			$maximum_height = $context['standard_height'];

		// assume resize is not necessary
		$adjust_height = $height;
		$adjust_width = $width;

		// the image is laid vertically
		if($height > $width) {

			// set adjusted dimensions
			if($height > $maximum_height) {
				$adjust_height = $maximum_height;
				$adjust_width = round($width * $adjust_height / $height);
			}

		// the image is laid horizontally
		} else {

			// set adjusted dimensions
			if($width > $maximum_width) {
				$adjust_width = $maximum_width;
				$adjust_height = round($height * $adjust_width / $width);
			}

		}

		// the image already fits in
		if(($adjust_width == $width) && ($adjust_height == $height))
			return FALSE;

		// back to the layout of stored pixels
		if($orientation >= 5) {
			list($width, $height) = array($height, $width);
			list($adjust_width, $adjust_height) = array($adjust_height, $adjust_width);
		}

		// create the adjusted image in memory
		$adjusted = NULL;
                if(Image::use_magic()) {
                    $adjusted = $image->resizeImage($adjust_width, $adjust_height, Imagick::FILTER_LANCZOS, 1);
                } else {
                    // true colors for JPEG, PNG and WebP (type 18), and transparency for PNG and WebP
                    if(($image_information[2] == 2 || $image_information[2] == 3 || $image_information[2] == 18) && is_callable('ImageCreateTrueColor') && ($adjusted = ImageCreateTrueColor($adjust_width, $adjust_height))) {
                            if(($image_information[2] == 3) || ($image_information[2] == 18)) {
                                imagealphablending($adjusted, FALSE);
                                imagesavealpha($adjusted, TRUE);
                                imagefill($adjusted, 0, 0, imagecolorallocatealpha($adjusted, 0, 0, 0, 127));
                            }
                            ImageCopyResampled($adjusted, $image, 0, 0, 0, 0, $adjust_width, $adjust_height, $width, $height);
                    }
                    if((!$adjusted) && is_callable('ImageCreate') && ($adjusted = ImageCreate($adjust_width, $adjust_height))) {
                            ImageCopyResized($adjusted, $image, 0, 0, 0, 0, $adjust_width, $adjust_height, $width, $height);
                    }
                }

		// GD drops EXIF data, so pixels have to be put upright
		if($adjusted && ($orientation > 1))
			$adjusted = Image::straighten($adjusted, $orientation);

		// sanity check
		if(!$adjusted) {
			if($verbose)
				Logger::error(sprintf(i18n::s('Impossible to adjust image %s.'), $file_name));
			return FALSE;
		}

		// save the adjusted image in the file system
		$result = FALSE;
                if(Image::use_magic()) {
                    $result = $image->writeImage($original);
                } else {
                    if(($image_information[2] == 1) && is_callable('ImageGIF'))
                            ImageGIF($adjusted, $original);
                    elseif(($image_information[2] == 2) && is_callable('ImageJPEG'))
                            ImageJPEG($adjusted, $original, IMG_JPEG_QUALITY);
                    elseif(($image_information[2] == 18) && is_callable('imagewebp'))
                            imagewebp($adjusted, $original);
                    elseif((($image_information[2] == 1) || ($image_information[2] == 3)) && is_callable('ImagePNG'))
                            ImagePNG($adjusted, $original);
                    else {
                            if($verbose)
                                    Logger::error(sprintf(i18n::s('Cannot write adjusted image to %s.'), $original));
                            return FALSE;
                    }
                }

		// job done
                // GD images are freed by PHP when the function returns
                if(Image::use_magic())
                    $image->destroy();
		return TRUE;

	}
        
        /**
	 * provide direct url to image
	 */
        public function get_permalink() {
            global $context;
            
            $path   = $context['url_to_root'].Files::get_path($this->anchor,'images').'/';
            
            
            return $path.$this->item['image_name'];
        }
        
        /**
	 * provide classe name with all static functions on this kind of anchor
	 * 
	 * @return a class name
	 */
	function get_static_group_class() {
	    return 'Images';
	}
        
        /**
	 * provide url to thumbnail
	 */
        public function get_thumbnail_url() {
            global $context;
            
            $path   = $context['url_to_root'].Files::get_path($this->anchor,'images').'/';
            
            return $path.$this->item['thumbnail_name'];
        }
        
        /**
	 * load the related item
	 *
	 * @see shared/anchor.php
	 *
	 * @param int the id of the record to load
	 * @param boolean TRUE to always fetch a fresh instance, FALSE to enable cache
	 */
	function load_by_id($id, $mutable=FALSE) {
		$this->item = Images::get($id);
	}

	/**
	 * position a background image
	 *
	 * @param string image name
	 * @return string to be integrated into background CSS rule
	 *
	 */
	public static function as_background($name) {
		$repeat = 'repeat';
		if(strpos($name, '-x.'))
			$repeat = 'repeat-x top left';
		elseif(strpos($name, '-m.'))
			$repeat = 'no-repeat top center';
		elseif(strpos($name, '-b.'))
			$repeat = 'repeat-x bottom left';
		elseif(strpos($name, '-bm.'))
			$repeat = 'no-repeat bottom center';
		elseif(strpos($name, '-bl.'))
			$repeat = 'no-repeat bottom left';
		elseif(strpos($name, '-br.'))
			$repeat = 'no-repeat bottom right';
		elseif(strpos($name, '-l.'))
			$repeat = 'no-repeat top left';
		elseif(strpos($name, '-r.'))
			$repeat = 'no-repeat top right';
		elseif(strpos($name, '-y.'))
			$repeat = 'repeat-y top left';
		elseif(strpos($name, '-ym.'))
			$repeat = 'repeat-y top center';
		elseif(strpos($name, '-yr.'))
			$repeat = 'repeat-y top right';

		$text = 'url('.$name.') '.$repeat;
		return $text;
	}
        
	/**
	 * read the orientation of a photo from its EXIF data
	 *
	 * Phones save pixels as they come from the sensor, and mention separately how to display them.
	 * With Imagick the EXIF data is preserved on write, therefore there is nothing to change.
	 *
	 * @param string the full path to the file
	 * @param array image information, as provided by GetImageSize()
	 * @return int 1 to 8, as per EXIF specification, 1 meaning that the image is already upright
	 */
	private static function get_orientation($path, $image_information) {

		// only JPEG files are considered, and the exif extension is optional
		if(Image::use_magic() || ($image_information[2] != 2) || !is_callable('exif_read_data'))
			return 1;

		// only headers are read, and corrupted data is ignored
		$exif = @exif_read_data($path, 'IFD0');
		if(!is_array($exif) || !isset($exif['Orientation']))
			return 1;

		$orientation = intval($exif['Orientation']);
		return (($orientation >= 1) && ($orientation <= 8)) ? $orientation : 1;
	}

	/**
	 * put a GD image upright
	 *
	 * To be called after the resize, because a rotation duplicates the image in memory.
	 *
	 * @param object the GD image
	 * @param int EXIF orientation, from 1 to 8
	 * @return object the GD image to use, or FALSE on error
	 */
	private static function straighten($image, $orientation) {

		// mirrored images
		if(in_array($orientation, array(2, 5, 7)))
			imageflip($image, IMG_FLIP_HORIZONTAL);
		elseif($orientation == 4)
			imageflip($image, IMG_FLIP_VERTICAL);

		// angles are counter-clockwise
		if($orientation == 3)
			return imagerotate($image, 180, 0);
		if(($orientation == 6) || ($orientation == 7))
			return imagerotate($image, 270, 0);
		if(($orientation == 5) || ($orientation == 8))
			return imagerotate($image, 90, 0);

		return $image;
	}

         /**
         * Open a image and get informations
         * @param string $path to file image
         * @return array with image, width and height, or false
         */
        private static function open($path,$verbose=false) {
            // get file name
            $file_name = basename($path);
            
            if(Image::use_magic()) {
                
                $image = new Imagick($path);
                $image_information = array(
                    $image->getimagewidth(),
                    $image->getimageheight(),
                );
                
            } else {
            

                // ensure this is a valid file
                if(!$image_information = Safe::GetImageSize($path)) {
                        if($verbose)
                            Logger::error(sprintf(i18n::s('No image information in %s.'), $file_name));
                        return FALSE;
                }

                // GIF image
                if(($image_information[2] == 1) && is_callable('ImageCreateFromGIF'))
                        $image = ImageCreateFromGIF($path);

                // JPEG image
                elseif(($image_information[2] == 2) && is_callable('ImageCreateFromJPEG'))
                        $image = ImageCreateFromJPEG($path);

                // PNG image
                elseif(($image_information[2] == 3) && is_callable('ImageCreateFromPNG'))
                        $image = ImageCreateFromPNG($path);
                
                // webp image
                elseif(($image_information[2] == 18) && is_callable('imagecreatefromwebp'))
                        $image = imagecreatefromwebp($path);
                
                // sanity check
                if(!isset($image)) {

                    Logger::debug(sprintf(i18n::s('No GD support, or unknown image type in %s.'), $file_name));
                    return FALSE;
                }
            
            }
            
            $info = array($image, $image_information);
            
            
            return $info;
        }

	/**
	 * create a thumbnail
	 *
	 * @param string the full path to the original file
	 * @param string the pull path to write the thumbnail
	 * @param boolean TRUE to resize to 60x60
	 * @param boolean TRUE to see error messages, if any
	 * @return TRUE on success, FALSE on error
	 */
	public static function shrink($original, $target, $fixed=FALSE, $verbose=TRUE) {
		global $context;
                
                $file_name = basename($original);

		$open = Image::open($original, $verbose);
                if($open === FALSE) return FALSE;
                
                list($image, $image_information) = $open;
                
                // actual width
		$width = $image_information[0];

		// standard width
		if($fixed)
			$maximum_width = 60;
		elseif(isset($context['thumbnail_width']) && ($context['thumbnail_width'] >= 32))
			$maximum_width = $context['thumbnail_width'];
		else
			$maximum_width = 300;
                
        // actual height
		$height = $image_information[1];

		// standard height
		if($fixed)
			$maximum_height = 60;
		elseif(isset($context['thumbnail_height']) && ($context['thumbnail_height'] >= 32))
			$maximum_height = $context['thumbnail_height'];
		else
			$maximum_height = 300;

		// limits apply to the picture as it is displayed
		$orientation = Image::get_orientation($original, $image_information);
		if($orientation >= 5)
			list($width, $height) = array($height, $width);

		// assume resize is not necessary
		$thumbnail_height = $height;
		$thumbnail_width = $width;

		// the image is laid vertically
		if($height > $width) {

			// set the thumbnail size
			if($height > $maximum_height) {
				$thumbnail_height = $maximum_height;
				$thumbnail_width = round($width * $thumbnail_height / $height);
			}

		// the image is laid horizontally
		} else {

			// set the thumbnail size
			if($width > $maximum_width) {
				$thumbnail_width = $maximum_width;
				$thumbnail_height = round($height * $thumbnail_width / $width);
			}

		}

		// create target folder for the thumbnail
		if($target_path = dirname($target))
			Safe::make_path($target_path);

		// we already have a small image
		if(($thumbnail_width == $width) && ($thumbnail_height == $height)) {

			// copy file content to the thumbnail
			if(!copy($original, $target)) {
				if($verbose)
					Logger::error(sprintf(i18n::s('Cannot copy image to %s'), $target));
				return FALSE;
			}

			// this will be filtered by umask anyway
			Safe::chmod($target, $context['file_mask']);

			// job done
			return TRUE;

		}

		// back to the layout of stored pixels
		if($orientation >= 5) {
			list($width, $height) = array($height, $width);
			list($thumbnail_width, $thumbnail_height) = array($thumbnail_height, $thumbnail_width);
		}

		// create the thumbnail in memory
		$thumbnail = NULL;
                if(Image::use_magic()) {
                    $thumbnail = $image->resizeImage($thumbnail_width, $thumbnail_height, Imagick::FILTER_LANCZOS, 1);
                } else {
                    // true colors for JPEG, PNG and WebP (type 18), and transparency for PNG and WebP
                    if(($image_information[2] == 2 || $image_information[2] == 3 || $image_information[2] == 18) && is_callable('ImageCreateTrueColor') && ($thumbnail = ImageCreateTrueColor($thumbnail_width, $thumbnail_height))) {
                            if(($image_information[2] == 3) || ($image_information[2] == 18)) {
                                imagealphablending($thumbnail, FALSE);
                                imagesavealpha($thumbnail, TRUE);
                                imagefill($thumbnail, 0, 0, imagecolorallocatealpha($thumbnail, 0, 0, 0, 127));
                            }
                            ImageCopyResampled($thumbnail, $image, 0, 0, 0, 0, $thumbnail_width, $thumbnail_height, $width, $height);
                    }
                    if((!$thumbnail) && is_callable('ImageCreate') && ($thumbnail = ImageCreate($thumbnail_width, $thumbnail_height))) {
                            ImageCopyResized($thumbnail, $image, 0, 0, 0, 0, $thumbnail_width, $thumbnail_height, $width, $height);
                    }
                }

		// GD drops EXIF data, so pixels have to be put upright
		if($thumbnail && ($orientation > 1))
			$thumbnail = Image::straighten($thumbnail, $orientation);

		// sanity check
		if(!$thumbnail) {
			if($verbose)
				Logger::error(sprintf(i18n::s('Impossible to skrink image %s'), $file_name));
			return FALSE;
		}

		// save the thumbnail in the file system
		$result = FALSE;
                if(Image::use_magic()) {
                    $result = $image->writeImage($target);
                } else {
                    if(($image_information[2] == 1) && is_callable('ImageGIF'))
                            ImageGIF($thumbnail, $target);
                    elseif(($image_information[2] == 2) && is_callable('ImageJPEG'))
                            ImageJPEG($thumbnail, $target, IMG_JPEG_QUALITY);
                    elseif(($image_information[2] == 18) && is_callable('imagewebp'))
                            imagewebp($thumbnail, $target);
                    elseif((($image_information[2] == 1) || ($image_information[2] == 3)) && is_callable('ImagePNG'))
                            ImagePNG($thumbnail, $target);
                    else {
                            if($verbose)
                                    Logger::error(sprintf(i18n::s('Impossible to write to %s.'), $target));
                            return FALSE;
                    }
                }

		// this will be filtered by umask anyway
		Safe::chmod($target, $context['file_mask']);

		// job done
                // GD images are freed by PHP when the function returns
                if(Image::use_magic())
                    $image->destroy();
		return TRUE;

	}

	/**
	 * process one uploaded image
	 *
	 * @param string file name
	 * @param string path to the file
	 * @param boolean TRUE to not report on errors
	 * @return boolean TRUE on correct processing, FALSE otherwise
	 */
	public static function upload($file_name, $file_path, $silent=FALSE) {
		global $context, $_REQUEST;

		// we accept only valid images
		if(!$image_information = Safe::GetImageSize($file_path.$file_name)) {
			if(!$silent)
				Logger::error(sprintf(i18n::s('No image information in %s'), $file_path.$file_name));
			return FALSE;

		// we accept only gif, jpeg, png and webp
		} elseif(($image_information[2] != 1) 
                        && ($image_information[2] != 2) 
                        && ($image_information[2] != 3)
                        && ($image_information[2] != 18)
                        ) {
			if(!$silent)
				Logger::error(sprintf(i18n::s('Rejected file type %s'), $file_name));
			return FALSE;

		// post-upload processing
		} else {

			// create folders
			$_REQUEST['thumbnail_name'] = 'thumbs/'.$file_name;

			// derive a thumbnail image
			if(isset($_REQUEST['action']) && ($_REQUEST['action'] == 'set_as_avatar'))
				Image::shrink($file_path.$file_name, $file_path.$_REQUEST['thumbnail_name'], TRUE, !$silent);
			else
				Image::shrink($file_path.$file_name, $file_path.$_REQUEST['thumbnail_name'], FALSE, !$silent);

			// always limit the size of avatar images
			if(isset($_REQUEST['action']) && ($_REQUEST['action'] == 'set_as_avatar')) {
				if(Image::adjust($file_path.$file_name, TRUE, 'avatar'))
					$_REQUEST['image_size'] = Safe::filesize($file_path.$file_name);

			// always limit the size of icon images
			} elseif(isset($_REQUEST['action']) && ($_REQUEST['action'] == 'set_as_icon')) {
				if(Image::adjust($file_path.$file_name, TRUE, 'avatar'))
					$_REQUEST['image_size'] = Safe::filesize($file_path.$file_name);

			// resize the image where applicable
			} elseif(isset($_REQUEST['automatic_process'])) {
				if(Image::adjust($file_path.$file_name, TRUE, 'standard'))
					$_REQUEST['image_size'] = Safe::filesize($file_path.$file_name);

			}

			return TRUE;
		}

	}
        
        /**
         * Check if imagick class is available
         * @global type $context
         * @return boolean
         */
        private static function use_magic() {
            global $context;
            
            $use = class_exists('imagick') && isset($context['image_use_imagemagick']) && $context['image_use_imagemagick'] == 'Y';
            
            return $use;
        }

}

// load localized strings
if(is_callable(array('i18n', 'bind')))
	i18n::bind('images');

?>