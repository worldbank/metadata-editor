<?php

class DdiVariable
{

    private $namespaces = array();
    private $metadata=array();
    private $variable=array();


    public function __construct($xmlObj)
    {   
        require_once dirname(__FILE__).'/JsonSerializer.php';
        require_once dirname(__FILE__).'/../../Date_formats.php';
        $this->variable= $this->tranform_ddi_variable($xmlObj);
    }


    function variable_xml_to_array(&$xml_obj)
    {
        $xml = new JsonSerializer($xml_obj->asXML());
        $xml_json=json_encode($xml,JSON_PRETTY_PRINT);
        return json_decode($xml_json,true);
    }


    function get_element_value($path,$metadata=NULL)
    {
        if(!$metadata){
            $metadata=$this->variable_metadata;
        }

        $element=NULL;
        $output=NULL;

        if(isset($metadata[$path])){
            $element=$metadata[$path];
        }
        
        //attributes/non-array
        if(!empty($element) && !is_array($element)){
            return $element;
        }

        //array type        
        if(!empty($element) && count($element)>1){
            $output=[];
            foreach($element as $idx=>$item){
                $output[]=$this->get_element_text($item);
            }
        }
        else if(!empty($element) && count($element)==1){            
            if(isset($element[0])){
                $output=$this->get_element_text($element[0]);
            }
        }

        return $output;
    }

    function get_element_text($element)
    {
        if (isset($element['_text'])){
            return $element['_text'];
        }
    }


    /**
     * 
     *  works on a non-repeated element only
     * 
     */
    function get_simple_element($name,$metadata=NULL)
    {
        if(!$metadata){
            $metadata=$this->variable_metadata;
        }

        if(isset($metadata[$name])){
            if(isset($metadata[$name][0])){
                return $metadata[$name][0];
            }
        }
    }


    function get_repeatable_element($name,$metadata=NULL)
    {
        if(!$metadata){
            $metadata=$this->variable_metadata;
        }

        if(isset($metadata[$name])){            
            return $metadata[$name];
        }
    }


    function get_attribute_value($element,$att_name)
    {
        if(!empty($element) && isset($element['@attr'][$att_name])){
            return $element['@attr'][$att_name];
        }
    }


    /**
     * 
     * Convert to JSON schema format
     **/ 
    private function tranform_ddi_variable(&$xml_obj)
    {
        $var_array=$this->variable_xml_to_array($xml_obj);
        $var_array=$var_array['var'];
        $this->variable_metadata=$var_array;

        $wgt_attr = $this->get_attribute_value($var_array, 'wgt');
        $wgt_var_attr = $this->get_attribute_value($var_array, 'wgt-var');
        $is_weight = ($wgt_attr === 'wgt' || $wgt_attr === '1' || $wgt_attr === 1) ? 1 : 0;

        $output=array(
            "file_id"=> $this->get_attribute_value($var_array,'files'),
            "vid"=> $this->get_attribute_value($var_array,'ID'),
            "name"=> $this->get_attribute_value($var_array,'name'),
            "var_intrvl"=> $this->get_attribute_value($var_array,'intrvl'),
            "var_dcml"=> $this->get_attribute_value($var_array,'dcml'),
            "var_wgt"=> $is_weight,
            "var_wgt_ref"=> $wgt_var_attr ? (string)$wgt_var_attr : '',
            "var_is_wgt"=> $is_weight ? 'wgt' : ''
        );

        //location
        $location=$this->get_simple_element('location');
        $output["loc_start_pos"] = $this->get_attribute_value($location,'StartPos');
        $output["loc_end_pos"] = $this->get_attribute_value($location,'EndPos');
        $output["loc_width"] = $this->get_attribute_value($location,'width');
        $output["loc_rec_seg_no"] = $this->get_attribute_value($location,'RecSegNo');

        $output["labl"] = $this->get_element_value('labl');
        $output["var_imputation"] = $this->get_text_value($xml_obj,'imputation');
        $output["var_security"] = $this->get_text_value($xml_obj,'security');
        $output["var_respunit"] = $this->get_text_value($xml_obj,'respUnit');
        $output["var_analysis_unit"] = $this->get_text_value($xml_obj,'anlysUnit');

        //question
        $question=$this->get_simple_element('qstn');
        $output["var_qstn_preqtxt"] = $this->get_text_value($xml_obj,'preQTxt','qstn');
        $output["var_qstn_qstnlit"] = $this->get_text_value($xml_obj,'qstnLit','qstn');
        $output["var_qstn_postqtxt"] = $this->get_text_value($xml_obj,'postQTxt','qstn');
        $output["var_qstn_ivulnstr"] = $this->get_text_value($xml_obj,'ivuInstr','qstn');
        $output["var_forward"] = $this->get_skip_value('forward',$question);
        $output["var_backward"] = $this->get_skip_value('backward',$question);

        $output["var_universe"] = $this->get_text_value($xml_obj,'universe');
        $output["var_universe_clusion"] = $this->get_attribute_value($this->get_simple_element('universe'),'clusion');

        //sumStat
        $sum_stats=[];
        $sum_stats_list=(array)$this->get_repeatable_element('sumStat');
        foreach($sum_stats_list as $idx=>$item){
            $sum_stats[]=array(
                'value'=>$this->get_element_text($item),
                'type'=>$this->get_attribute_value($item,'type'),                
                'wgtd'=>$this->get_attribute_value($item,'wgtd')
            );
        }
        $output["var_sumstat"]=$sum_stats;
        $output["var_txt"] = $this->get_text_value($xml_obj,'txt');

        $has_positive_invd = $this->sumstat_has_positive_invd($sum_stats);

        //Category repeated field
        $categories=[];
        $category_list=(array)$this->get_repeatable_element('catgry');
        foreach($category_list as $idx=>$item){
            $category_stats=array();

            if(isset($item['catStat'])){
                foreach($item['catStat'] as $cat_stat){
                    $category_stats[]=array(
                        'value'=>$this->get_element_text($cat_stat),
                        'type'=>$this->get_attribute_value($cat_stat,'type'),
                        'wgtd'=>$this->get_attribute_value($cat_stat,'wgtd'),
                    );
                }
            }

            $cat_value = $this->get_element_text($this->get_simple_element('catValu',$item));
            $missing_attr = $this->get_attribute_value($item,'missing');
            // System missing: use sumStat invd in the editor; skip catgry even when @missing is absent (some DDI files omit it on Sysmiss)
            if ($this->is_sysmiss_category_value($cat_value)
                && ($this->ddi_catgry_marked_missing($missing_attr) || $has_positive_invd)) {
                continue;
            }

            $row = array(
                'value'=>$cat_value,
                'labl'=>$this->get_element_text($this->get_simple_element('labl',$item)),
                'stats'=>$category_stats
            );
            $cat_txt = $this->get_element_text($this->get_simple_element('txt',$item));
            if ($cat_txt !== null && trim((string) $cat_txt) !== '') {
                $row['txt'] = $cat_txt;
            }
            if ($this->ddi_catgry_marked_missing($missing_attr)) {
                $row['is_missing'] = ($missing_attr === 'Y' || $missing_attr === 'y' || $missing_attr === '1' || $missing_attr === 1) ? 'Y' : (string)$missing_attr;
            }
            $categories[] = $row;
        }
        $output['var_catgry']=$categories;

        // Populate var_invalrng.values from categories with is_missing=1 or missing='Y'
        $missing_values = array();
        foreach($categories as $cat) {
            if (isset($cat['is_missing']) && 
                ($cat['is_missing'] == '1' || $cat['is_missing'] == 'Y' || $cat['is_missing'] == 1 || $cat['is_missing'] === true)) {
                if (isset($cat['value']) && $cat['value'] !== null && $cat['value'] !== '') {
                    $missing_values[] = (string)$cat['value'];
                }
            }
        }
        // <invalrng>: <item VALUE> codes and <range min max> ranges (exclusive bounds are
        // read as inclusive — the editor stores inclusive ranges).
        $missing_ranges = array();
        $invalrng = $this->get_simple_element('invalrng');
        if (!empty($invalrng)) {
            foreach ((array) $this->get_repeatable_element('item', $invalrng) as $item) {
                $value = $this->get_attribute_value($item, 'VALUE');
                if ($value !== null && $value !== '') {
                    $missing_values[] = (string) $value;
                }
            }
            foreach ((array) $this->get_repeatable_element('range', $invalrng) as $range) {
                $min = $this->get_attribute_value($range, 'min');
                $max = $this->get_attribute_value($range, 'max');
                if ($min === null || $min === '') {
                    $min = $this->get_attribute_value($range, 'minExclusive');
                }
                if ($max === null || $max === '') {
                    $max = $this->get_attribute_value($range, 'maxExclusive');
                }
                $min = ($min === null || $min === '' || !is_numeric($min)) ? null : $min + 0;
                $max = ($max === null || $max === '' || !is_numeric($max)) ? null : $max + 0;
                if ($min !== null || $max !== null) {
                    $missing_ranges[] = array('min' => $min, 'max' => $max);
                }
            }
        }

        $output['var_invalrng'] = array('values' => array_values(array_unique($missing_values)));
        if ($missing_ranges) {
            $output['var_invalrng']['ranges'] = $missing_ranges;
        }

        $output["var_codinstr"] = $this->get_text_value($xml_obj,'codInstr');
        
        $concepts=[];
        $concept_list=(array)$this->get_repeatable_element('concept');        
        foreach($concept_list as $idx=>$item){
            $concepts[]=array(
                'title'=>$this->get_element_text($item),
                'vocab'=>$this->get_attribute_value($item,'vocab'),
                'uri'=>$this->get_attribute_value($item,'vocabURI'),
            );
        }
        $output["var_concept"] = $concepts;

        //derivation - var_derivation holds the description (drvdesc) only;
        //drvcmd and @var are not stored
        $output["var_derivation"] = $this->get_derivation_value();

        //stdCatgry - DDI form: <stdCatgry date="" URI="">name</stdCatgry>
        //also accepts child elements (<name>, <source>, <date>, <uri>) as written by Editor_DDI_Writer
        $std_catgry=$this->get_simple_element('stdCatgry');
        if (is_array($std_catgry) && !empty($std_catgry)){
            $std=array(
                'name'=>$this->get_element_text($std_catgry),
                'source'=>null,
                'date'=>$this->get_attribute_value($std_catgry,'date'),
                'uri'=>$this->get_attribute_value($std_catgry,'URI')
            );
            foreach(array_keys($std) as $std_key){
                if (($std[$std_key]===null || $std[$std_key]==='') && isset($std_catgry[$std_key])){
                    $std[$std_key]=$this->get_element_text($this->get_simple_element($std_key,$std_catgry));
                }
            }
            $std=array_filter($std,function($v){ return $v!==null && $v!==''; });
            if (!empty($std)){
                $output["var_std_catgry"]=array($std); //editor stores as a one-row array
            }
        }
        
        //format
        $var_format=$this->get_simple_element('varFormat');
        $output['var_format']=array(
            "type" => $this->get_attribute_value($var_format,'type'),
            "schema" => $this->get_attribute_value($var_format,'schema'),
            "category" => $this->get_attribute_value($var_format,'category'),
            "name" => $this->get_attribute_value($var_format,'formatname')
        );
        // DDI category is date | time | currency | other and has no datetime: the format
        // name decides (date + %tc reads back as datetime), see Date_formats.
        $ddi_category = $output['var_format']['category'];
        $date_category = Date_formats::from_ddi($ddi_category, $output['var_format']['name']);
        // An ISO 8601 pattern (written by the editor for date variables) gives the
        // category and the date pattern for that detail.
        $iso = Date_formats::from_ddi_pattern($output['var_format']['name']);
        if ($iso !== null) {
            $date_category = $iso['category'];
            $output['var_format']['pattern'] = $iso['pattern'];
        }
        if ($date_category !== null) {
            $output['var_format']['category'] = $date_category;
        } elseif (!in_array($ddi_category, array('currency', 'other'), true)) {
            $output['var_format']['category'] = null;
        }

        $output["var_notes"] = $this->get_text_value($xml_obj,'notes');

        //range
        $range=$this->get_simple_element('range',$this->get_simple_element('valrng'));
        $output['var_valrng']=array(
            "range"=>array(
                'min'=>$this->get_attribute_value($range,'min'),
                'max'=>$this->get_attribute_value($range,'max')
            )
        );                
        return $output;
    }


    /**
     * Text of a child element as a single string.
     *
     * Repeated elements are joined by newline, and inline markup (e.g. <emph>, <p>)
     * is reduced to its text, so string fields never end up as arrays or lose content.
     *
     * @param SimpleXMLElement $xml_obj var element
     * @param string $name child element name
     * @param string|null $parent read from the first child with this name (e.g. qstn)
     * @return string|null
     */
    private function get_text_value($xml_obj,$name,$parent=null)
    {
        $node=dom_import_simplexml($xml_obj);

        if ($parent!==null){
            $parents=$this->get_child_nodes($node,$parent);
            if (empty($parents)){
                return null;
            }
            $node=$parents[0];
        }

        $parts=array();
        foreach($this->get_child_nodes($node,$name) as $child){
            $text=trim($this->get_node_text($child));
            if ($text!==''){
                $parts[]=$text;
            }
        }

        return empty($parts) ? null : implode("\n",$parts);
    }

    private function get_child_nodes($node,$name)
    {
        $nodes=array();
        foreach($node->childNodes as $child){
            if ($child->nodeType===XML_ELEMENT_NODE && $child->localName===$name){
                $nodes[]=$child;
            }
        }
        return $nodes;
    }

    /**
     * Node text, with a line break after block-level markup
     */
    private function get_node_text($node)
    {
        $text='';
        foreach($node->childNodes as $child){
            if ($child->nodeType===XML_TEXT_NODE || $child->nodeType===XML_CDATA_SECTION_NODE){
                $text.=$child->nodeValue;
            }
            else if ($child->nodeType===XML_ELEMENT_NODE){
                $text.=$this->get_node_text($child);
                if (in_array($child->localName,array('p','br','div','head','item','itm','li'),true)){
                    $text=rtrim($text)."\n";
                }
            }
        }
        return $text;
    }


    /**
     * qstn/forward or qstn/backward: text, or the @qstn IDREFS when the element has no text
     */
    private function get_skip_value($name,$question)
    {
        if (!is_array($question) || !isset($question[$name])){
            return null;
        }

        $text=$this->get_element_value($name,$question);
        if (is_array($text)){
            $text=implode("\n",array_filter($text,'strlen'));
        }
        if ($text!==null && trim((string)$text)!==''){
            return trim((string)$text);
        }

        return $this->get_attribute_value($this->get_simple_element($name,$question),'qstn');
    }

    /**
     * derivation/drvdesc text (repeated drvdesc joined by newline)
     */
    private function get_derivation_value()
    {
        $derivation=$this->get_simple_element('derivation');
        if (!is_array($derivation) || empty($derivation)){
            return null;
        }

        $parts=array();
        if (isset($derivation['drvdesc'])){
            $value=$this->get_element_value('drvdesc',$derivation);
            $value=is_array($value) ? $value : array($value);
            foreach($value as $v){
                if ($v!==null && trim($v)!==''){
                    $parts[]=trim($v);
                }
            }
        }

        //plain text inside <derivation> (no child elements)
        if (empty($parts)){
            $text=$this->get_element_text($derivation);
            if ($text!==null && $text!==''){
                $parts[]=$text;
            }
        }

        return empty($parts) ? null : implode("\n",$parts);
    }


    public function get_id(){
        return $this->get_key('vid');
    }

    public function get_file_id(){
        return $this->get_key('file_id');
    }

    public function get_name(){
        return $this->get_key('name');
    }

    public function get_label(){
        return $this->get_key('labl');
    }

    public function get_question(){
        return $this->get_key('var_qstn_qstnlit');
    }

    public function get_categories(){
        return $this->get_key('var_catgry');
    }

    public function get_notes(){
        return $this->get_key('var_notes');
    }

    public function get_txt(){
        return $this->get_key('var_txt');
    }
    

    public function get_categories_str()
    {
        $categories=$this->get_categories();

        if(!is_array($categories)){
            return null;
        }

        if (empty($categories)){
            return null;
        }

        $categories_labl=array_column($categories,"labl");
        $categories=array_merge($categories_labl,array_column($categories,"label"));
        $categories=array_unique(explode(" ",implode(" ",$categories)));

        return implode(" ",$categories);
    }

    /**
     * DDI catgry @missing is truthy (Y / 1).
     */
    private function ddi_catgry_marked_missing($missing_attr)
    {
        if ($missing_attr === null || $missing_attr === '') {
            return false;
        }
        return $missing_attr === 'Y' || $missing_attr === 'y' || $missing_attr === '1' || $missing_attr === 1;
    }

    private function is_sysmiss_category_value($value)
    {
        return strcasecmp(trim((string)$value), 'Sysmiss') === 0;
    }

    private function sumstat_has_positive_invd(array $sum_stats)
    {
        foreach ($sum_stats as $ss) {
            if (!isset($ss['type']) || $ss['type'] !== 'invd' || !isset($ss['value'])) {
                continue;
            }
            $v = $ss['value'];
            if ($v === '' || $v === null) {
                continue;
            }
            if (is_numeric($v) && (float)$v > 0) {
                return true;
            }
        }
        return false;
    }

    public function get_metadata_array(){
        return $this->variable;
    }


    //find an item by their key
    public function get_key($key)
    {
        if (array_key_exists($key,$this->variable))
        {
            return $this->variable[$key];
        }

        return false;
    }

}