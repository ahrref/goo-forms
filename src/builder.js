/**
 * Goo Forms — form builder.
 *
 * Everything typed here is rendered by React as text (never as HTML), and the server cleans the
 * whole definition again when it is saved.
 */
import {
	createRoot,
	useEffect,
	useMemo,
	useRef,
	useState,
} from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import {
	Button,
	CheckboxControl,
	Notice,
	SelectControl,
	Spinner,
	TabPanel,
	TextControl,
	TextareaControl,
	ToggleControl,
} from '@wordpress/components';

const cfg = window.gooBuilder || {};
const t = cfg.i18n || {};
const TYPES = Object.fromEntries(
	( cfg.fieldTypes || [] ).map( ( x ) => [ x.type, x ] )
);
const uid = () =>
	Array.from( window.crypto.getRandomValues( new Uint8Array( 7 ) ), ( b ) =>
		b.toString( 16 ).padStart( 2, '0' )
	)
		.join( '' )
		.slice( 0, 13 );

const emptyConfig = () => ( {
	fields: [],
	button: { text: '', conditionalLogic: null },
	notifications: [
		{
			id: uid(),
			name: 'Admin',
			isActive: true,
			toType: 'email',
			to: '{admin_email}',
			routing: [],
			fromName: '',
			replyTo: '',
			bcc: '',
			subject: '{form_title}',
			message: '{all_fields}',
			conditionalLogic: null,
		},
	],
	confirmations: [],
	settings: {
		honeypot: true,
		speedCheck: true,
		speedSeconds: 3,
		labelPlacement: 'top',
		progress: 'bar',
		retentionPolicy: 'retain',
		retentionDays: 365,
	},
} );

const OPERATORS = [
	[ 'is', t.op_is ],
	[ 'isnot', t.op_isnot ],
	[ '>', t.op_gt ],
	[ '<', t.op_lt ],
	[ 'contains', t.op_contains ],
	[ 'starts_with', t.op_starts_with ],
	[ 'ends_with', t.op_ends_with ],
].map( ( [ value, label ] ) => ( { value, label } ) );

// Fields a rule may point at: inputs with a value, except files.
const logicFields = ( fields, selfId ) =>
	fields.filter(
		( f ) =>
			TYPES[ f.type ]?.hasInput && f.type !== 'file' && f.id !== selfId
	);
const fieldName = ( f ) => `${ f.label || t.untitled } (#${ f.id })`;

function RuleRow( { rule, fields, onChange, onRemove, extra } ) {
	const target = fields.find( ( f ) => f.id === rule.fieldId );
	const choices =
		target && TYPES[ target.type ]?.hasChoices
			? target.choices || []
			: null;
	return (
		<div className="goo-b-row">
			{ extra }
			<SelectControl
				__nextHasNoMarginBottom
				value={ String( rule.fieldId ) }
				options={ fields.map( ( f ) => ( {
					value: String( f.id ),
					label: fieldName( f ),
				} ) ) }
				onChange={ ( v ) =>
					onChange( {
						...rule,
						fieldId: parseInt( v, 10 ),
						value: '',
					} )
				}
			/>
			<SelectControl
				__nextHasNoMarginBottom
				value={ rule.operator }
				options={ OPERATORS }
				onChange={ ( v ) => onChange( { ...rule, operator: v } ) }
			/>
			{ choices ? (
				<SelectControl
					__nextHasNoMarginBottom
					value={ rule.value }
					options={ [
						{ value: '', label: '—' },
						...choices.map( ( c ) => ( {
							value: c.value || c.text,
							label: c.text,
						} ) ),
					] }
					onChange={ ( v ) => onChange( { ...rule, value: v } ) }
				/>
			) : (
				<TextControl
					__nextHasNoMarginBottom
					value={ rule.value }
					onChange={ ( v ) => onChange( { ...rule, value: v } ) }
				/>
			) }
			<Button icon="no-alt" label={ t.remove } onClick={ onRemove } />
		</div>
	);
}

function LogicEditor( {
	logic,
	fields,
	onChange,
	verbs = [ t.show, t.hide ],
} ) {
	if ( ! fields.length ) {
		return <p className="description">{ t.noLogicFields }</p>;
	}
	const on = !! logic;
	const value = logic || { actionType: 'show', logicType: 'all', rules: [] };
	const newRule = () => ( {
		fieldId: fields[ 0 ].id,
		operator: 'is',
		value: '',
	} );
	return (
		<div className="goo-b-logic">
			<ToggleControl
				__nextHasNoMarginBottom
				label={ t.logicEnable }
				checked={ on }
				onChange={ ( v ) =>
					onChange(
						v
							? {
									...value,
									rules: value.rules.length
										? value.rules
										: [ newRule() ],
								}
							: null
					)
				}
			/>
			{ on && (
				<>
					<div className="goo-b-row">
						<SelectControl
							__nextHasNoMarginBottom
							value={ value.actionType }
							options={ [
								{ value: 'show', label: verbs[ 0 ] },
								{ value: 'hide', label: verbs[ 1 ] },
							] }
							onChange={ ( v ) =>
								onChange( { ...value, actionType: v } )
							}
						/>
						<SelectControl
							__nextHasNoMarginBottom
							value={ value.logicType }
							options={ [
								{ value: 'all', label: t.ifAll },
								{ value: 'any', label: t.ifAny },
							] }
							onChange={ ( v ) =>
								onChange( { ...value, logicType: v } )
							}
						/>
					</div>
					{ value.rules.map( ( r, i ) => (
						<RuleRow
							key={ i }
							rule={ r }
							fields={ fields }
							onChange={ ( nr ) =>
								onChange( {
									...value,
									rules: value.rules.map( ( x, j ) =>
										j === i ? nr : x
									),
								} )
							}
							onRemove={ () => {
								const rules = value.rules.filter(
									( x, j ) => j !== i
								);
								onChange(
									rules.length ? { ...value, rules } : null
								);
							} }
						/>
					) ) }
					<Button
						variant="secondary"
						size="small"
						onClick={ () =>
							onChange( {
								...value,
								rules: [ ...value.rules, newRule() ],
							} )
						}
					>
						{ t.addRule }
					</Button>
				</>
			) }
		</div>
	);
}

function ChoicesEditor( { choices, onChange } ) {
	const set = ( i, patch ) =>
		onChange(
			choices.map( ( c, j ) => ( j === i ? { ...c, ...patch } : c ) )
		);
	return (
		<div>
			<strong>{ t.choices }</strong>
			{ choices.map( ( c, i ) => (
				<div className="goo-b-row" key={ i }>
					<TextControl
						__nextHasNoMarginBottom
						placeholder={ t.choiceText }
						value={ c.text }
						onChange={ ( v ) => set( i, { text: v } ) }
					/>
					<TextControl
						__nextHasNoMarginBottom
						placeholder={ t.choiceValue }
						value={ c.value }
						onChange={ ( v ) => set( i, { value: v } ) }
					/>
					<Button
						icon="no-alt"
						label={ t.remove }
						onClick={ () =>
							onChange( choices.filter( ( x, j ) => j !== i ) )
						}
					/>
				</div>
			) ) }
			<Button
				variant="secondary"
				size="small"
				onClick={ () =>
					onChange( [ ...choices, { text: '', value: '' } ] )
				}
			>
				{ t.addChoice }
			</Button>
		</div>
	);
}

function FieldSettings( { field, fields, onChange } ) {
	const type = TYPES[ field.type ];
	const has = ( k ) => type.supports.includes( k );
	const set = ( patch ) => onChange( { ...field, ...patch } );
	const text = ( k, extra = {} ) =>
		has( k ) && (
			<TextControl
				__nextHasNoMarginBottom
				label={ t[ k ] }
				value={ field[ k ] ?? '' }
				onChange={ ( v ) => set( { [ k ]: v } ) }
				{ ...extra }
			/>
		);
	const exts = field.allowedExtensions || [];
	return (
		<div className="goo-b-settings">
			<p className="description">
				{ type.label } · { t.fieldId }: { field.id }
			</p>
			{ text( 'label' ) }
			{ has( 'description' ) && (
				<TextareaControl
					__nextHasNoMarginBottom
					label={ t.description }
					rows={ 2 }
					value={ field.description || '' }
					onChange={ ( v ) => set( { description: v } ) }
				/>
			) }
			{ has( 'required' ) && (
				<ToggleControl
					__nextHasNoMarginBottom
					label={ t.required }
					checked={ !! field.required }
					onChange={ ( v ) => set( { required: v } ) }
				/>
			) }
			{ type.hasChoices && (
				<ChoicesEditor
					choices={ field.choices || [] }
					onChange={ ( v ) => set( { choices: v } ) }
				/>
			) }
			{ text( 'placeholder' ) }
			{ text( 'defaultValue' ) }
			{ has( 'content' ) && (
				<TextareaControl
					__nextHasNoMarginBottom
					label={ t.content }
					rows={ 6 }
					value={ field.content || '' }
					onChange={ ( v ) => set( { content: v } ) }
				/>
			) }
			{ text( 'maxLength', { type: 'number', min: 0 } ) }
			{ text( 'min', { type: 'number' } ) }
			{ text( 'max', { type: 'number' } ) }
			{ text( 'dateMin', { type: 'date' } ) }
			{ text( 'dateMax', { type: 'date' } ) }
			{ has( 'allowedExtensions' ) && (
				<div>
					<strong>{ t.allowedExtensions }</strong>
					<div className="goo-b-ext">
						{ ( cfg.extensions || [] ).map( ( e ) => (
							<CheckboxControl
								__nextHasNoMarginBottom
								key={ e }
								label={ e }
								checked={ exts.includes( e ) }
								onChange={ ( v ) =>
									set( {
										allowedExtensions: v
											? [ ...exts, e ]
											: exts.filter( ( x ) => x !== e ),
									} )
								}
							/>
						) ) }
					</div>
				</div>
			) }
			{ text( 'maxFileSize', { type: 'number', min: 0, max: 100 } ) }
			{ text( 'cssClass' ) }
			{ has( 'conditionalLogic' ) && (
				<LogicEditor
					logic={ field.conditionalLogic }
					fields={ logicFields( fields, field.id ) }
					onChange={ ( v ) => set( { conditionalLogic: v } ) }
				/>
			) }
		</div>
	);
}

function FieldsTab( { config, setConfig } ) {
	const [ selected, setSelected ] = useState( null );
	const [ over, setOver ] = useState( null );
	const drag = useRef( null );
	const fields = config.fields;
	const setFields = ( next ) => setConfig( { ...config, fields: next } );
	const nextId = () =>
		fields.reduce( ( m, f ) => Math.max( m, f.id ), 0 ) + 1;

	const make = ( type ) => {
		const d = TYPES[ type ];
		const f = {
			id: nextId(),
			type,
			label: d.label,
			description: '',
			required: false,
			placeholder: '',
			defaultValue: '',
			cssClass: '',
			conditionalLogic: null,
		};
		if ( d.hasChoices ) {
			f.choices = [
				{ text: '1', value: '1' },
				{ text: '2', value: '2' },
			];
		}
		if ( type === 'file' ) {
			f.allowedExtensions = [ 'jpg', 'jpeg', 'png', 'pdf' ];
			f.maxFileSize = 0;
		}
		return f;
	};
	const insert = ( type, at = fields.length ) => {
		const f = make( type );
		const next = [ ...fields ];
		next.splice( at, 0, f );
		setFields( next );
		setSelected( f.id );
	};
	const move = ( from, to ) => {
		if ( from === to || to < 0 || to >= fields.length ) {
			return;
		}
		const next = [ ...fields ];
		const [ item ] = next.splice( from, 1 );
		next.splice( to, 0, item );
		setFields( next );
	};
	const drop = ( at ) => {
		const d = drag.current;
		drag.current = null;
		setOver( null );
		if ( ! d ) {
			return;
		}
		if ( d.type ) {
			insert( d.type, at );
		} else {
			move( d.index, d.index < at ? at - 1 : at );
		}
	};
	const current = fields.find( ( f ) => f.id === selected );

	return (
		<div className="goo-b-grid">
			<div className="goo-b-panel">
				<h2>{ t.addField }</h2>
				<div className="goo-b-palette">
					{ Object.values( TYPES ).map( ( d ) => (
						<Button
							key={ d.type }
							variant="secondary"
							draggable
							onDragStart={ () =>
								( drag.current = { type: d.type } )
							}
							onClick={ () => insert( d.type ) }
						>
							{ d.label }
						</Button>
					) ) }
				</div>
			</div>

			<div
				className="goo-b-panel goo-b-canvas"
				onDragOver={ ( e ) => e.preventDefault() }
				onDrop={ ( e ) => {
					e.preventDefault();
					drop( fields.length );
				} }
			>
				{ ! fields.length && (
					<div className="goo-b-empty">{ t.emptyCanvas }</div>
				) }
				{ fields.map( ( f, i ) => (
					<div
						key={ f.id }
						className={ `goo-b-item${ f.id === selected ? ' is-selected' : '' }${ over === i ? ' is-over' : '' }${ f.type === 'page' ? ' is-page' : '' }` }
						draggable
						role="button"
						tabIndex={ 0 }
						onClick={ () => setSelected( f.id ) }
						onKeyDown={ ( e ) =>
							e.key === 'Enter' && setSelected( f.id )
						}
						onDragStart={ () => ( drag.current = { index: i } ) }
						onDragOver={ ( e ) => {
							e.preventDefault();
							setOver( i );
						} }
						onDragLeave={ () => setOver( null ) }
						onDrop={ ( e ) => {
							e.preventDefault();
							e.stopPropagation();
							drop( i );
						} }
					>
						<div className="goo-b-item-main">
							<div className="goo-b-item-label">
								{ f.label || t.untitled }
								{ f.required ? ' *' : '' }
							</div>
							<div className="goo-b-item-meta">
								{ TYPES[ f.type ]?.label } · #{ f.id }
								{ f.conditionalLogic ? ` · ${ t.logic }` : '' }
							</div>
						</div>
						<div className="goo-b-item-actions">
							<Button
								icon="arrow-up-alt2"
								label={ t.moveUp }
								disabled={ i === 0 }
								onClick={ ( e ) => (
									e.stopPropagation(),
									move( i, i - 1 )
								 ) }
							/>
							<Button
								icon="arrow-down-alt2"
								label={ t.moveDown }
								disabled={ i === fields.length - 1 }
								onClick={ ( e ) => (
									e.stopPropagation(),
									move( i, i + 1 )
								 ) }
							/>
							<Button
								icon="admin-page"
								label={ t.duplicate }
								onClick={ ( e ) => {
									e.stopPropagation();
									const copy = {
										...JSON.parse( JSON.stringify( f ) ),
										id: nextId(),
									};
									const next = [ ...fields ];
									next.splice( i + 1, 0, copy );
									setFields( next );
									setSelected( copy.id );
								} }
							/>
							<Button
								icon="trash"
								label={ t.remove }
								isDestructive
								onClick={ ( e ) => {
									e.stopPropagation();
									setFields(
										fields.filter( ( x ) => x.id !== f.id )
									);
								} }
							/>
						</div>
					</div>
				) ) }
			</div>

			<div className="goo-b-panel">
				<h2>{ t.fieldSettings }</h2>
				{ current ? (
					<FieldSettings
						field={ current }
						fields={ fields }
						onChange={ ( nf ) =>
							setFields(
								fields.map( ( x ) =>
									x.id === nf.id ? nf : x
								)
							)
						}
					/>
				) : (
					<p className="description">{ t.selectField }</p>
				) }
			</div>
		</div>
	);
}

function SettingsTab( { config, setConfig } ) {
	const s = config.settings || {};
	const set = ( patch ) =>
		setConfig( { ...config, settings: { ...s, ...patch } } );
	const toggle = ( k ) => (
		<ToggleControl
			__nextHasNoMarginBottom
			label={ t[ k ] }
			checked={ !! s[ k ] }
			onChange={ ( v ) => set( { [ k ]: v } ) }
		/>
	);
	const text = ( k, extra = {} ) => (
		<TextControl
			__nextHasNoMarginBottom
			label={ t[ k ] }
			value={ s[ k ] ?? '' }
			onChange={ ( v ) => set( { [ k ]: v } ) }
			{ ...extra }
		/>
	);
	return (
		<div className="goo-b-narrow">
			<div className="goo-b-box">
				<TextareaControl
					__nextHasNoMarginBottom
					label={ t.description }
					rows={ 2 }
					value={ s.description || '' }
					onChange={ ( v ) => set( { description: v } ) }
				/>
				{ toggle( 'showTitle' ) }
				<SelectControl
					__nextHasNoMarginBottom
					label={ t.labelPlacement }
					value={ s.labelPlacement || 'top' }
					options={ [
						{ value: 'top', label: t.labelTop },
						{ value: 'side', label: t.labelSide },
					] }
					onChange={ ( v ) => set( { labelPlacement: v } ) }
				/>
				<SelectControl
					__nextHasNoMarginBottom
					label={ t.progress }
					value={ s.progress || 'bar' }
					options={ [
						{ value: 'bar', label: t.progressBar },
						{ value: 'steps', label: t.progressSteps },
						{ value: 'none', label: t.progressNone },
					] }
					onChange={ ( v ) => set( { progress: v } ) }
				/>
				<TextControl
					__nextHasNoMarginBottom
					label={ t.buttonText }
					value={ config.button?.text || '' }
					onChange={ ( v ) =>
						setConfig( {
							...config,
							button: { ...config.button, text: v },
						} )
					}
				/>
				<h3>{ t.buttonLogic }</h3>
				<LogicEditor
					logic={ config.button?.conditionalLogic }
					fields={ logicFields( config.fields ) }
					onChange={ ( v ) =>
						setConfig( {
							...config,
							button: { ...config.button, conditionalLogic: v },
						} )
					}
				/>
			</div>
			<div className="goo-b-box">
				<h3>{ t.restrictions }</h3>
				{ toggle( 'limitEntries' ) }
				{ s.limitEntries && (
					<>
						<div className="goo-b-row">
							{ text( 'limitCount', { type: 'number', min: 0 } ) }
							<SelectControl
								__nextHasNoMarginBottom
								label={ t.limitPeriod }
								value={ s.limitPeriod || '' }
								options={ [
									[ '', t.periodAll ],
									[ 'day', t.periodDay ],
									[ 'week', t.periodWeek ],
									[ 'month', t.periodMonth ],
									[ 'year', t.periodYear ],
								].map( ( [ value, label ] ) => ( {
									value,
									label,
								} ) ) }
								onChange={ ( v ) => set( { limitPeriod: v } ) }
							/>
						</div>
						{ text( 'limitMessage' ) }
					</>
				) }
				{ toggle( 'schedule' ) }
				{ s.schedule && (
					<>
						<div className="goo-b-row">
							{ text( 'scheduleStart', {
								type: 'datetime-local',
							} ) }
							{ text( 'scheduleEnd', {
								type: 'datetime-local',
							} ) }
						</div>
						{ text( 'scheduleMessage' ) }
					</>
				) }
				{ toggle( 'requireLogin' ) }
				{ s.requireLogin && text( 'requireLoginMessage' ) }
			</div>
			<div className="goo-b-box">
				<h3>{ t.spam }</h3>
				{ toggle( 'honeypot' ) }
				{ toggle( 'speedCheck' ) }
				{ s.speedCheck &&
					text( 'speedSeconds', {
						type: 'number',
						min: 1,
						max: 60,
					} ) }
			</div>
			<div className="goo-b-box">
				<h3>{ t.privacy }</h3>
				{ toggle( 'preventIP' ) }
				<div className="goo-b-row">
					<SelectControl
						__nextHasNoMarginBottom
						label={ t.retentionPolicy }
						value={ s.retentionPolicy || 'retain' }
						options={ [
							{ value: 'retain', label: t.retain },
							{ value: 'trash', label: t.trash },
							{ value: 'delete', label: t.delete },
						] }
						onChange={ ( v ) => set( { retentionPolicy: v } ) }
					/>
					{ s.retentionPolicy &&
						s.retentionPolicy !== 'retain' &&
						text( 'retentionDays', { type: 'number', min: 1 } ) }
				</div>
			</div>
		</div>
	);
}

function ListTab( { items, onChange, addLabel, blank, render } ) {
	const set = ( i, patch ) =>
		onChange(
			items.map( ( x, j ) => ( j === i ? { ...x, ...patch } : x ) )
		);
	return (
		<div className="goo-b-narrow">
			{ items.map( ( item, i ) => (
				<div className="goo-b-box" key={ item.id }>
					{ render( item, ( patch ) => set( i, patch ), i ) }
					{ ( i > 0 || ! item.isDefault ) && (
						<p>
							<Button
								isDestructive
								variant="link"
								onClick={ () =>
									onChange(
										items.filter( ( x, j ) => j !== i )
									)
								}
							>
								{ t.remove }
							</Button>
						</p>
					) }
				</div>
			) ) }
			<Button
				variant="secondary"
				onClick={ () => onChange( [ ...items, blank() ] ) }
			>
				{ addLabel }
			</Button>
		</div>
	);
}

function NotificationsTab( { config, setConfig } ) {
	const lf = logicFields( config.fields );
	return (
		<ListTab
			items={ config.notifications || [] }
			onChange={ ( v ) => setConfig( { ...config, notifications: v } ) }
			addLabel={ t.addNotification }
			blank={ () => ( {
				id: uid(),
				name: '',
				isActive: true,
				toType: 'email',
				to: '{admin_email}',
				routing: [],
				fromName: '',
				replyTo: '',
				bcc: '',
				subject: '{form_title}',
				message: '{all_fields}',
				conditionalLogic: null,
			} ) }
			render={ ( n, set ) => (
				<>
					<div className="goo-b-row">
						<TextControl
							__nextHasNoMarginBottom
							label={ t.name }
							value={ n.name }
							onChange={ ( v ) => set( { name: v } ) }
						/>
						<ToggleControl
							__nextHasNoMarginBottom
							label={ t.active }
							checked={ !! n.isActive }
							onChange={ ( v ) => set( { isActive: v } ) }
						/>
					</div>
					<SelectControl
						__nextHasNoMarginBottom
						label={ t.sendTo }
						value={ n.toType }
						options={ [
							{ value: 'email', label: t.toEmail },
							{ value: 'routing', label: t.toRouting },
						] }
						onChange={ ( v ) => set( { toType: v } ) }
					/>
					{ n.toType === 'email' && (
						<TextControl
							__nextHasNoMarginBottom
							help={ t.sendToHelp }
							value={ n.to }
							onChange={ ( v ) => set( { to: v } ) }
						/>
					) }
					{ n.toType === 'routing' && ! lf.length && (
						<p className="description">{ t.noLogicFields }</p>
					) }
					{ n.toType === 'routing' && !! lf.length && (
						<>
							{ ( n.routing || [] ).map( ( r, i ) => (
								<RuleRow
									key={ i }
									rule={ r }
									fields={ lf }
									extra={
										<TextControl
											__nextHasNoMarginBottom
											type="email"
											placeholder={ t.routingEmail }
											value={ r.email || '' }
											onChange={ ( v ) =>
												set( {
													routing: n.routing.map(
														( x, j ) =>
															j === i
																? {
																		...x,
																		email: v,
																	}
																: x
													),
												} )
											}
										/>
									}
									onChange={ ( nr ) =>
										set( {
											routing: n.routing.map( ( x, j ) =>
												j === i ? { ...x, ...nr } : x
											),
										} )
									}
									onRemove={ () =>
										set( {
											routing: n.routing.filter(
												( x, j ) => j !== i
											),
										} )
									}
								/>
							) ) }
							<Button
								variant="secondary"
								size="small"
								onClick={ () =>
									set( {
										routing: [
											...( n.routing || [] ),
											{
												email: '',
												fieldId: lf[ 0 ].id,
												operator: 'is',
												value: '',
											},
										],
									} )
								}
							>
								{ t.addRule }
							</Button>
						</>
					) }
					<div className="goo-b-row">
						<TextControl
							__nextHasNoMarginBottom
							label={ t.fromName }
							value={ n.fromName }
							onChange={ ( v ) => set( { fromName: v } ) }
						/>
						<TextControl
							__nextHasNoMarginBottom
							label={ t.replyTo }
							value={ n.replyTo }
							onChange={ ( v ) => set( { replyTo: v } ) }
						/>
						<TextControl
							__nextHasNoMarginBottom
							label={ t.bcc }
							value={ n.bcc }
							onChange={ ( v ) => set( { bcc: v } ) }
						/>
					</div>
					<TextControl
						__nextHasNoMarginBottom
						label={ t.subject }
						value={ n.subject }
						onChange={ ( v ) => set( { subject: v } ) }
					/>
					<TextareaControl
						__nextHasNoMarginBottom
						label={ t.message }
						help={ t.messageHelp }
						rows={ 6 }
						value={ n.message }
						onChange={ ( v ) => set( { message: v } ) }
					/>
					<LogicEditor
						logic={ n.conditionalLogic }
						fields={ lf }
						verbs={ [ t.use, t.dontUse ] }
						onChange={ ( v ) => set( { conditionalLogic: v } ) }
					/>
				</>
			) }
		/>
	);
}

function ConfirmationsTab( { config, setConfig } ) {
	const lf = logicFields( config.fields );
	return (
		<ListTab
			items={ config.confirmations || [] }
			onChange={ ( v ) => setConfig( { ...config, confirmations: v } ) }
			addLabel={ t.addConfirmation }
			blank={ () => ( {
				id: uid(),
				name: '',
				isDefault: false,
				type: 'message',
				message: '',
				pageId: 0,
				url: '',
				queryString: '',
				conditionalLogic: null,
			} ) }
			render={ ( c, set, i ) => (
				<>
					{ i === 0 && (
						<p className="description">{ t.defaultConfirmation }</p>
					) }
					<TextControl
						__nextHasNoMarginBottom
						label={ t.name }
						value={ c.name }
						onChange={ ( v ) => set( { name: v } ) }
					/>
					<SelectControl
						__nextHasNoMarginBottom
						label={ t.type }
						value={ c.type }
						options={ [
							{ value: 'message', label: t.typeMessage },
							{ value: 'page', label: t.typePage },
							{ value: 'redirect', label: t.typeRedirect },
						] }
						onChange={ ( v ) => set( { type: v } ) }
					/>
					{ c.type === 'message' && (
						<TextareaControl
							__nextHasNoMarginBottom
							label={ t.message }
							rows={ 4 }
							value={ c.message }
							onChange={ ( v ) => set( { message: v } ) }
						/>
					) }
					{ c.type === 'page' && (
						<TextControl
							__nextHasNoMarginBottom
							type="number"
							min={ 0 }
							label={ t.pageId }
							value={ c.pageId || '' }
							onChange={ ( v ) =>
								set( { pageId: parseInt( v, 10 ) || 0 } )
							}
						/>
					) }
					{ c.type === 'redirect' && (
						<TextControl
							__nextHasNoMarginBottom
							type="url"
							label={ t.url }
							value={ c.url }
							onChange={ ( v ) => set( { url: v } ) }
						/>
					) }
					{ c.type !== 'message' && (
						<TextControl
							__nextHasNoMarginBottom
							label={ t.queryString }
							value={ c.queryString }
							onChange={ ( v ) => set( { queryString: v } ) }
						/>
					) }
					{ i > 0 && (
						<LogicEditor
							logic={ c.conditionalLogic }
							fields={ lf }
							verbs={ [ t.use, t.dontUse ] }
							onChange={ ( v ) => set( { conditionalLogic: v } ) }
						/>
					) }
				</>
			) }
		/>
	);
}

function App() {
	const [ formId, setFormId ] = useState( cfg.formId || 0 );
	const [ title, setTitle ] = useState( '' );
	const [ config, setConfigRaw ] = useState( emptyConfig );
	const [ loading, setLoading ] = useState( !! cfg.formId );
	const [ saving, setSaving ] = useState( false );
	const [ notice, setNotice ] = useState( null );
	const [ dirty, setDirty ] = useState( false );

	const setConfig = ( c ) => {
		setConfigRaw( c );
		setDirty( true );
	};
	const load = ( form ) => {
		setTitle( form.title );
		setConfigRaw( {
			fields: form.fields,
			button: form.button,
			notifications: form.notifications,
			confirmations: form.confirmations,
			settings: form.settings,
		} );
		setDirty( false );
	};

	useEffect( () => {
		if ( ! cfg.formId ) {
			return;
		}
		apiFetch( { path: `/goo-forms/v1/forms/${ cfg.formId }` } )
			.then( load )
			.catch( () => setNotice( { status: 'error', text: t.loadFailed } ) )
			.finally( () => setLoading( false ) );
	}, [] );

	useEffect( () => {
		const warn = ( e ) => {
			if ( dirty ) {
				e.preventDefault();
				e.returnValue = t.unsaved;
			}
		};
		window.addEventListener( 'beforeunload', warn );
		return () => window.removeEventListener( 'beforeunload', warn );
	}, [ dirty ] );

	const save = () => {
		setSaving( true );
		setNotice( null );
		const req = formId
			? apiFetch( {
					path: `/goo-forms/v1/forms/${ formId }`,
					method: 'PUT',
					data: { title, config },
				} )
			: apiFetch( {
					path: '/goo-forms/v1/forms',
					method: 'POST',
					data: { title, config },
				} );
		req.then( ( form ) => {
			load( form ); // The server's cleaned version is what is shown from now on.
			if ( ! formId ) {
				setFormId( form.id );
				window.history.replaceState(
					null,
					'',
					`${ cfg.editUrl }&form=${ form.id }`
				);
			}
			setNotice( { status: 'success', text: t.saved } );
		} )
			.catch( ( e ) =>
				setNotice( {
					status: 'error',
					text: e?.message || t.saveFailed,
				} )
			)
			.finally( () => setSaving( false ) );
	};

	const tabs = useMemo(
		() => [
			{ name: 'fields', title: t.tabFields },
			{ name: 'settings', title: t.tabSettings },
			{ name: 'notifications', title: t.tabNotifications },
			{ name: 'confirmations', title: t.tabConfirmations },
		],
		[]
	);

	if ( loading ) {
		return <Spinner />;
	}
	return (
		<div className="goo-b">
			<div className="goo-b-head">
				<div className="goo-b-title">
					<TextControl
						__nextHasNoMarginBottom
						label={ t.formTitle }
						hideLabelFromVision
						placeholder={ t.formTitle }
						value={ title }
						onChange={ ( v ) => (
							setTitle( v ),
							setDirty( true )
						 ) }
					/>
				</div>
				{ !! formId && (
					<span>
						{ t.shortcode }:{ ' ' }
						<code>{ `[goo_form id="${ formId }"]` }</code>
					</span>
				) }
				{ !! formId && (
					<Button
						variant="tertiary"
						href={ `${ cfg.entriesUrl }&form=${ formId }` }
					>
						{ t.viewEntries }
					</Button>
				) }
				<Button variant="tertiary" href={ cfg.listUrl }>
					{ t.backToForms }
				</Button>
				<Button
					variant="primary"
					isBusy={ saving }
					disabled={ saving }
					onClick={ save }
				>
					{ saving ? t.saving : t.save }
				</Button>
			</div>
			{ notice && (
				<Notice
					status={ notice.status }
					onRemove={ () => setNotice( null ) }
				>
					{ notice.text }
				</Notice>
			) }
			<TabPanel tabs={ tabs }>
				{ ( tab ) => (
					<div className="goo-b-tab">
						{ tab.name === 'fields' && (
							<FieldsTab
								config={ config }
								setConfig={ setConfig }
							/>
						) }
						{ tab.name === 'settings' && (
							<SettingsTab
								config={ config }
								setConfig={ setConfig }
							/>
						) }
						{ tab.name === 'notifications' && (
							<NotificationsTab
								config={ config }
								setConfig={ setConfig }
							/>
						) }
						{ tab.name === 'confirmations' && (
							<ConfirmationsTab
								config={ config }
								setConfig={ setConfig }
							/>
						) }
					</div>
				) }
			</TabPanel>
		</div>
	);
}

const root = document.getElementById( 'goo-builder-root' );
if ( root ) {
	createRoot( root ).render( <App /> );
}
